<?php

declare(strict_types=1);

namespace App\Presentation\Cli\Worker;

use AMQPChannel;
use App\Application\MakeSitePictures\Data\PictureRound;
use App\Application\MakeSitePictures\MakeSitePictures;
use App\Application\PurgeItems\Data\PurgeRound;
use App\Application\PurgeItems\PurgeItems;
use App\Application\ReadOrderMails\Data\ReadingRound;
use App\Application\ReadOrderMails\ReadOrderMails;
use App\Application\RenewSiteKits\Data\RenewRound;
use App\Application\RenewSiteKits\RenewSiteKits;
use App\Application\SendOrderAlerts\Data\AlertRound;
use App\Application\SendOrderAlerts\SendOrderAlerts;
use App\Application\SendReminders\Data\ReminderRound;
use App\Application\SendReminders\SendReminders;
use App\Presentation\Events\HandleEvent;
use App\Presentation\Events\Subscriptions;
use Generator;
use OpenTelemetry\Context\Context;
use PDO;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Throwable;
use Tkotosz\CloudEventsOutbox\Amqp\AmqpConsumer;
use Tkotosz\CloudEventsOutbox\Amqp\AmqpPublisher;
use Tkotosz\CloudEventsOutbox\Pdo\OutboxRelay;
use Turnout\Console\Outcome;
use Turnout\Console\Tone;
use Turnout\Pipeline\Ask;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Effects;
use Turnout\Pipeline\Stop;
use Turnout\Pipelines;

/**
 * The worker's rounds, until asked to stop: once a minute the reminders due sent (into the
 * outbox), the mails about orders read and what is due to be told of the orders sent, the missing
 * pictures of the owner's site made, once a day (and at the start) the site's copies made anew and the
 * items deleted more than 30 days ago purged; then the outbox sent to the broker, and the events
 * waiting on the service's queue handled. A round that fails is logged and the next one tries
 * again (a broker restarting, a database busy). After each round it reports, so a stop (Ctrl+C,
 * SIGTERM from `docker stop`) ends it between rounds.
 */
final readonly class Work
{
    public function __construct(
        private PDO $pdo,
        private AMQPChannel $channel,
        private HandleEvent $handle,
        private Pipelines $pipelines,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    /** @return Generator<int, Round, mixed, Outcome> */
    #[Effects]
    public function __invoke(WorkerInput $input): Generator
    {
        $relay = new OutboxRelay($this->pdo, new AmqpPublisher($this->channel));
        $consumer = new AmqpConsumer($this->channel, Subscriptions::QUEUE, Subscriptions::PATTERNS);
        $failed = new FailedRounds();
        $minute = '';
        $day = '';
        for ($round = 1;; ++$round) {
            $now = $this->clock->now();
            $scheduledDue = $now->format('Y-m-d H:i') !== $minute;
            $newDay = $now->format('Y-m-d') !== $day;
            $minute = $now->format('Y-m-d H:i');
            $day = $now->format('Y-m-d');
            $result = $this->round($relay, $consumer, $scheduledDue, $newDay);
            if ($result === null && $failed->oneMore()) {
                $this->logger->error('Worker rounds failed in a row: stopping, to start again with new connections', [
                    'rounds' => $failed->inARow(),
                ]);

                return Outcome::failure(
                    "{$failed->inARow()} rounds failed in a row: stopping, so the container starts again with new"
                    . ' connections',
                );
            }
            if ($result !== null) {
                $failed->none();
            }
            [$sent, $handled] = $result ?? [0, 0];
            if ($input->once || (yield from Ask::for(new Round($round, $sent, $handled))) instanceof Stop) {
                return Outcome::text()->with(Tone::Note, "Stopped after $round rounds");
            }
            if ($sent === 0 && $handled === 0) {
                sleep($input->pause);
            }
        }
    }

    /**
     * The scheduled jobs: every minute the reminders, the orders and the pictures, once a day (and at the start) the
     * site's copies and the purge. The copies first: what should not be in them is read until then.
     */
    private function scheduled(bool $newDay): void
    {
        if ($newDay) {
            $renewed = $this->pipelines->run(RenewSiteKits::class, new RenewRound());
            if ($renewed instanceof BrokenPipe) {
                $this->logger->error('Making the copies for the site anew failed: {message}', [
                    'message' => $renewed->exception->getMessage(),
                ]);
            }
        }
        $sent = $this->pipelines->run(SendReminders::class, new ReminderRound());
        if ($sent instanceof BrokenPipe) {
            $this->logger->error('Sending reminders failed: {message}', ['message' => $sent->exception->getMessage()]);
        } elseif ($sent->count > 0) {
            $this->logger->info('Reminders sent', ['count' => $sent->count]);
        }
        $this->orders();
        $this->pictures();
        if ($newDay) {
            $purged = $this->pipelines->run(PurgeItems::class, new PurgeRound());
            if ($purged instanceof BrokenPipe) {
                $this->logger->error('Purging failed: {message}', ['message' => $purged->exception->getMessage()]);
            } else {
                $this->logger->info('Purged deleted items', ['count' => $purged->count]);
            }
        }
    }

    /** The mails about orders read (one is a request to Claude: some seconds), then what is due told. */
    private function orders(): void
    {
        $read = $this->pipelines->run(ReadOrderMails::class, new ReadingRound());
        if ($read instanceof BrokenPipe) {
            $this->logger->error('Reading order mails failed: {message}', [
                'message' => $read->exception->getMessage(),
            ]);
        } elseif ($read->stopped !== null) {
            $this->logger->warning('Order mails wait: {reason}', ['reason' => $read->stopped->reason]);
        } elseif ($read->count > 0) {
            $this->logger->info('Order mails read', ['count' => $read->count]);
        }
        $told = $this->pipelines->run(SendOrderAlerts::class, new AlertRound());
        if ($told instanceof BrokenPipe) {
            $this->logger->error('Sending order alerts failed: {message}', [
                'message' => $told->exception->getMessage(),
            ]);
        } elseif ($told->count > 0) {
            $this->logger->info('Order alerts sent', ['count' => $told->count]);
        }
    }

    /** The pictures of the kits on the owner's site that are still missing. */
    private function pictures(): void
    {
        $made = $this->pipelines->run(MakeSitePictures::class, new PictureRound());
        if ($made instanceof BrokenPipe) {
            $this->logger->error('Making pictures for the site failed: {message}', [
                'message' => $made->exception->getMessage(),
            ]);

            return;
        }
        if ($made->count > 0) {
            $this->logger->info('Pictures for the site made', ['count' => $made->count]);
        }
        if ($made->unreadable !== []) {
            $this->logger->warning('No pictures for the site could be made of these files', [
                'files' => $made->unreadable,
            ]);
        }
    }

    /**
     * A round on the root context: the scheduled jobs when due, then the outbox and the events. Its
     * spans (the jobs' runs, the outbox's queries, an event's consumer span) start traces of their
     * own, and its log lines name no trace. The worker's run has a span too (the container's
     * Observer), open as long as the worker runs: a round inside it would make the worker's whole
     * life one trace.
     *
     * @return array{int, int}|null how many events it sent, and handled; null when the round failed
     */
    private function round(OutboxRelay $relay, AmqpConsumer $consumer, bool $scheduledDue, bool $newDay): ?array
    {
        $scope = Context::getRoot()->activate();
        try {
            if ($scheduledDue) {
                $this->scheduled($newDay);
            }

            return $this->sendAndHandle($relay, $consumer);
        } finally {
            $scope->detach();
        }
    }

    /** @return array{int, int}|null how many events it sent, and handled; null when the round failed */
    private function sendAndHandle(OutboxRelay $relay, AmqpConsumer $consumer): ?array
    {
        $sent = 0;
        $handled = 0;
        try {
            // at most 100 of each a round, so a stop never waits long
            $sent = $relay->relay(100);
            $handled = $consumer->receive($this->handle, 100);
        } catch (Throwable $exception) {
            $this->logger->error(
                'A worker round failed: {message}',
                ['message' => $exception->getMessage(), 'exception' => $exception],
            );

            return null;
        }
        if ($sent > 0 || $handled > 0) {
            $this->logger->info('Worker round', ['sent' => $sent, 'handled' => $handled]);
        }

        return [$sent, $handled];
    }
}
