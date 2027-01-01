<?php

declare(strict_types=1);

namespace App\Tests;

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
use App\Infrastructure\InMemory\InMemoryInventory;
use App\Infrastructure\InMemory\InMemoryKits;
use App\Infrastructure\InMemory\InMemoryOrders;
use App\Infrastructure\InMemory\InMemorySiteKits;
use App\Tests\Support\GivenFiles;
use App\Tests\Support\SequenceIds;
use App\Tests\Support\TestClock;
use App\Tests\Support\ToldMailReader;
use DateTimeZone;
use PDO;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Tkotosz\Container\Container;
use Turnout\Kernel;
use Turnout\Trace\Traces;

/**
 * The application's own container (config/services.php, as the kernel boots it) with the in-memory
 * inventory, orders and kits in place of PostgreSQL, a mail reader that says what the test told it, a clock
 * the tests set, a site at example.org with files and pictures the tests give, ids counted up from one, the owner's
 * time zone, and an SQLite database in memory with the tables health and metrics read: what the
 * application tests (Behat calls `create()` for each scenario, behat.php), the port tests and the
 * end-to-end tests run on. No broker: nothing here sends or takes events.
 */
final class TestContainer
{
    private function __construct()
    {
    }

    /** @param array<string, string|object|null> $services more to put in place (a port test's stand-ins) */
    public static function create(array $services = []): Container
    {
        return self::kernel($services)->container();
    }

    /** @param array<string, string|object|null> $services */
    public static function kernel(array $services = []): Kernel
    {
        $zone = new DateTimeZone('Europe/Budapest');
        $inventory = new InMemoryInventory($zone);
        $clock = new TestClock();
        $orders = new InMemoryOrders($inventory);
        $reader = new ToldMailReader();
        $kits = new InMemoryKits($inventory);
        $site = new InMemorySiteKits($inventory, $kits);
        $files = new GivenFiles();

        return Kernel::boot(dirname(__DIR__), [
            InMemoryInventory::class => $inventory,
            Inventory::class => $inventory,
            InMemoryOrders::class => $orders,
            Orders::class => $orders,
            Kits::class => $kits,
            SiteKits::class => $site,
            SitePictures::class => $site,
            PublicKits::class => $site,
            Site::class => new Site('https://example.org'),
            GivenFiles::class => $files,
            Files::class => $files,
            PictureMaker::class => $files,
            ToldMailReader::class => $reader,
            MailReader::class => $reader,
            Ids::class => new SequenceIds(),
            TestClock::class => $clock,
            ClockInterface::class => $clock,
            DateTimeZone::class => $zone,
            PDO::class => self::database(),
            // what the service logs, kept out of the tests' output
            LoggerInterface::class => new NullLogger(),
            // no runs kept: a test's failures are its own output
            Traces::class => null,
            ...$services,
        ]);
    }

    /** SQLite in memory with the tables the health and metrics endpoints read. */
    public static function database(): PDO
    {
        $pdo = new PDO('sqlite::memory:', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('CREATE TABLE items (id TEXT PRIMARY KEY, status TEXT, deleted_at TEXT)');
        $pdo->exec('CREATE TABLE outbox (id TEXT PRIMARY KEY)');
        $pdo->exec('CREATE TABLE order_mails (id TEXT PRIMARY KEY, read_at TEXT)');
        $pdo->exec('CREATE TABLE site_kits (kit TEXT PRIMARY KEY, content TEXT)');

        return $pdo;
    }
}
