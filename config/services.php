<?php

declare(strict_types=1);

use App\Application\Shared\DefaultCurrency;
use App\Domain\Currency;
use App\Domain\Files;
use App\Domain\Ids;
use App\Domain\Inventory;
use App\Domain\Kits;
use App\Domain\MailReader;
use App\Domain\Orders;
use App\Domain\PictureMaker;
use App\Domain\PublicKits;
use App\Domain\Site;
use App\Domain\SiteKits;
use App\Domain\SitePictures;
use App\Infrastructure\Claude\ClaudeMailReader;
use App\Infrastructure\Events\CorrelationIdExtension;
use App\Infrastructure\Hub\HubFiles;
use App\Infrastructure\Pictures\VipsPictures;
use App\Infrastructure\Postgres\Connection;
use App\Infrastructure\Postgres\PostgresInventory;
use App\Infrastructure\Postgres\PostgresKits;
use App\Infrastructure\Postgres\PostgresOrders;
use App\Infrastructure\Postgres\PostgresPublicKits;
use App\Infrastructure\Postgres\PostgresSiteKits;
use App\Infrastructure\Uuid7Ids;
use App\Presentation\Cli\Cli;
use App\Presentation\Http\Api;
use App\Presentation\Http\Middleware;
use Monolog\Formatter\JsonFormatter;
use Monolog\Handler\StreamHandler;
use Monolog\Level;
use Monolog\Logger;
use Monolog\LogRecord;
use Nyholm\Psr7\Factory\Psr17Factory;
use OpenTelemetry\API\Globals;
use PersonalHub\Sdk\Actor\Actor;
use PersonalHub\Sdk\Actor\ActorExtension;
use PersonalHub\Sdk\Connections\Connections;
use PersonalHub\Sdk\Correlation\CorrelationId;
use PersonalHub\Sdk\Logging\LogContext;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpClient\Psr18Client;
use Tkotosz\CloudEventsOutbox\Amqp\AmqpUrl;
use Tkotosz\CloudEventsOutbox\EventRecorder;
use Tkotosz\CloudEventsOutbox\Pdo\Deduplication;
use Tkotosz\CloudEventsOutbox\Pdo\PdoOutbox;
use Tkotosz\CloudEventsOutbox\SystemClock;
use Tkotosz\CloudEventsOutbox\TraceContext;
use Tkotosz\Container\Container;
use Turnout\Application;
use Turnout\Console\Commands;
use Turnout\Environment;
use Turnout\Http\Middlewares;
use Turnout\OpenTelemetry\Spans;
use Turnout\Pipeline\Observer;
use Turnout\Trace\Keep;
use Turnout\Trace\Traces;

// What autowiring can't handle: every other class is created from its constructor. The settings
// come from environment variables (README, "The image").

// a setting the service cannot run without
$required = static fn (Container $c, string $name): string => $c->get(Environment::class)->variable($name)
    ?? throw new LogicException("$name is not set (README, \"The image\")");

return [
    // the service over HTTP, the middleware every request goes through first, its console commands
    Application::class => Api::class,
    Middlewares::class => Middleware::class,
    Commands::class => Cli::class,

    // its database and the message broker (the broker only for the worker and the migrations)
    PDO::class => static fn (Container $c): PDO => Connection::fromUrl($required($c, 'DATABASE_URL')),
    AMQPChannel::class => static fn (Container $c): AMQPChannel => AmqpUrl::channel(
        $required($c, 'MESSAGE_BROKER_URL'),
    ),

    // the items, purchases, categories, orders and kits, kept in PostgreSQL; ids as UUIDv7; days and reminders
    // in the owner's time zone (INVENTORY_TIME_ZONE, Europe/Budapest by default); an amount given
    // without a currency in the owner's (INVENTORY_CURRENCY, HUF by default)
    Inventory::class => PostgresInventory::class,
    Orders::class => PostgresOrders::class,
    Kits::class => PostgresKits::class,
    // the owner's site: which kits are on it, what its visitors read, and its pictures, made of files of the
    // hub's files service (FILES_URL). Without SITE_BASE_URL the hub has no site, and no kit can be put on it
    SiteKits::class => PostgresSiteKits::class,
    SitePictures::class => PostgresSiteKits::class,
    PublicKits::class => PostgresPublicKits::class,
    Site::class => static fn (Container $c): Site => new Site(
        $c->get(Environment::class)->variable('SITE_BASE_URL') ?? '',
    ),
    PictureMaker::class => VipsPictures::class,
    Files::class => static fn (Container $c): Files => new HubFiles(
        new Psr18Client(HttpClient::create(['timeout' => 30, 'max_duration' => 120]), new Psr17Factory()),
        $c->get(Environment::class)->variable('FILES_URL') ?? 'http://files:8080',
        $c->get(Environment::class)->variable('SERVICE_TOKEN') ?? '',
    ),
    Ids::class => Uuid7Ids::class,
    ClockInterface::class => SystemClock::class,
    DateTimeZone::class => static fn (Container $c): DateTimeZone => new DateTimeZone(
        $c->get(Environment::class)->variable('INVENTORY_TIME_ZONE') ?? 'Europe/Budapest',
    ),
    DefaultCurrency::class => static function (Container $c): DefaultCurrency {
        $currency = Currency::from($c->get(Environment::class)->variable('INVENTORY_CURRENCY') ?? 'HUF');
        if (!$currency instanceof Currency) {
            throw new LogicException('INVENTORY_CURRENCY is no ISO 4217 code (HUF, EUR)');
        }

        return new DefaultCurrency($currency);
    },

    // the mails about orders read by Claude, with the Anthropic key the owner gave the hub's
    // connections service (public/connections.yaml); nothing of either is logged or traced
    MailReader::class => static fn (Container $c): MailReader => new ClaudeMailReader(
        new Connections(
            HttpClient::create(),
            // without one connections refuses, and the mails wait: the rest of the service runs
            $c->get(Environment::class)->variable('SERVICE_TOKEN') ?? '',
            $c->get(ClockInterface::class),
            $c->get(Environment::class)->variable('CONNECTIONS_URL') ?? 'http://connections:8080',
        ),
        new Psr18Client(HttpClient::create(['timeout' => 60, 'max_duration' => 120]), new Psr17Factory()),
        $c->get(DefaultCurrency::class)->currency,
    ),

    // events: recorded in the outbox table in the change's transaction, with the trace and the
    // request's correlation id; handled once per event (Deduplication)
    EventRecorder::class => static fn (Container $c): EventRecorder => new EventRecorder(
        new PdoOutbox($c->get(PDO::class)),
        'inventory',
        [new TraceContext(), $c->get(CorrelationIdExtension::class), $c->get(ActorExtension::class)],
    ),
    // who does what is being done (personal-hub contract/events.md): the request's client, or
    // `system` outside a request
    Actor::class => static fn (): Actor => new Actor(),
    Deduplication::class => static fn (Container $c): Deduplication => new Deduplication($c->get(PDO::class)),

    // log lines: JSON on the error output, with service, level, correlationId and traceId
    // (personal-hub contract); LOG_LEVEL sets the lowest level written (info by default). The
    // kernel logs a step that threw with this logger (Turnout's LogFailures): its run's id
    // (`runId`, the name of the run's file in var/traces) is copied beside traceId, under "extra"
    CorrelationId::class => static fn (): CorrelationId => new CorrelationId(),
    LoggerInterface::class => static fn (Container $c): LoggerInterface => new Logger(
        'inventory',
        [new StreamHandler('php://stderr', match ($c->get(Environment::class)->variable('LOG_LEVEL')) {
            'debug' => Level::Debug,
            'notice' => Level::Notice,
            'warning' => Level::Warning,
            'error' => Level::Error,
            default => Level::Info,
        })->setFormatter(new JsonFormatter())],
        [
            new LogContext($c->get(CorrelationId::class), 'inventory'),
            static fn (LogRecord $record): LogRecord => is_string($record->context['runId'] ?? null)
                ? $record->with(extra: [...$record->extra, 'runId' => $record->context['runId']])
                : $record,
        ],
    ),

    // the runs where something broke (a step threw), kept to replay (README "Failed runs"):
    // without values (they may hold personal data), at most 200 a pipeline, the oldest removed
    // first, in var/traces (a volume where it runs). The tests keep none (TestContainer).
    Traces::class => static fn (): Traces => new Traces(
        dirname(__DIR__) . '/var/traces',
        Keep::Failures,
        values: false,
        most: 200,
        root: dirname(__DIR__),
    ),

    // a span for every run and each of its stages (tkotosz/turnout-opentelemetry), from the
    // tracer provider OpenTelemetry's autoloading set up (the OTEL_* settings): a run's span
    // is a child of the span current when it starts (the request's, an event's consumer span)
    Observer::class => static fn (): Observer => new Spans(Globals::tracerProvider()->getTracer('turnout')),
];
