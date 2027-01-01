<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Domain\Acquisition;
use App\Domain\Currency;
use App\Domain\Day;
use App\Domain\Inventory;
use App\Domain\Item;
use App\Domain\ItemFacts;
use App\Domain\ItemName;
use App\Domain\Money;
use App\Domain\Notification;
use App\Domain\Order;
use App\Domain\OrderLine;
use App\Domain\OrderMail;
use App\Domain\OrderMailKind;
use App\Domain\Orders;
use App\Domain\OrderStatus;
use App\Domain\Parcel;
use App\Domain\ParcelStatus;
use App\Domain\Purchase;
use App\Domain\PurchaseFacts;
use App\Domain\ReadingStop;
use App\Domain\Urgency;
use App\Domain\WaitingMail;
use App\Infrastructure\InMemory\InMemoryInventory;
use App\Infrastructure\InMemory\InMemoryOrders;
use App\Infrastructure\Postgres\Connection;
use App\Infrastructure\Postgres\Database;
use App\Infrastructure\Postgres\PostgresInventory;
use App\Infrastructure\Postgres\PostgresOrders;
use App\Infrastructure\Postgres\SiteCopies;
use Closure;
use DateTimeZone;
use LogicException;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Safe\DateTimeImmutable;
use Tkotosz\CloudEventsOutbox\EventRecorder;
use Tkotosz\CloudEventsOutbox\Pdo\PdoOutbox;
use Turnout\Database\Migrations;

use function Safe\json_decode;

/**
 * A contract test: the same cases for the in-memory orders the application tests use and the
 * PostgreSQL ones the service runs on (as `InventoryTest`), with what each announces.
 */
final class OrdersTest extends TestCase
{
    private const string A = '01a27107-0000-7000-8000-00000000000a';
    private const string B = '01a27107-0000-7000-8000-00000000000b';
    private const string P = '01a27107-0000-7000-8000-0000000000aa';
    private const string I = '01a27107-0000-7000-8000-0000000000ee';

    private static ?PDO $pdo = null;

    /** @return iterable<string, array{Closure(): array{Orders, Inventory, Closure(): list<string>}}> */
    public static function adapters(): iterable
    {
        yield 'in memory' => [static function (): array {
            $inventory = new InMemoryInventory(new DateTimeZone('Europe/Budapest'));

            return [new InMemoryOrders($inventory), $inventory, static fn (): array => $inventory->announced];
        }];
        yield 'PostgreSQL' => [self::postgres(...)];
    }

    protected function tearDown(): void
    {
        if (self::$pdo !== null) {
            self::$pdo->exec('DROP SCHEMA IF EXISTS contract_orders CASCADE');
            self::$pdo = null;
        }
    }

    /** @param Closure(): array{Orders, Inventory, Closure(): list<string>} $adapter */
    #[DataProvider('adapters')]
    public function testAnOrderIsKeptAsItWas(Closure $adapter): void
    {
        [$orders, , $announced] = $adapter();
        $order = new Order(
            self::A,
            'Bike Shop',
            'BS-1001',
            self::day('2026-12-10'),
            self::day('2026-12-15'),
            self::money('27980'),
            [
                new OrderLine('Pedals “Trail”', 2, self::money('24990.50'), true, 'Bikepacking', true),
                new OrderLine('Oil', 1, null, false),
            ],
            [new Parcel(
                'SP778001',
                'Swift Parcel',
                ParcelStatus::ReadyToPickUp,
                self::day('2026-12-15'),
                'Corner locker',
                '4711',
                self::day('2026-12-17'),
                true,
                self::day('2026-12-16'),
                self::at('2026-12-14T08:20:00.123456Z'),
            )],
            [new OrderMail('m1', 'Your order', 'Bike Shop', OrderMailKind::Ordered, self::at('2026-12-10T09:00:00Z'))],
            self::at('2026-12-11T09:00:00.5Z'),
            self::day('2026-12-16'),
            null,
            null,
            null,
            true,
            ['order:a:delivered'],
            self::at('2026-12-10T10:00:00.123456Z'),
            self::at('2026-12-14T10:00:00.654321Z'),
        );

        $orders->save($order, 'created');

        self::assertEquals($order, $orders->order(self::A));
        self::assertEquals([$order], $orders->open());
        self::assertSame([], $orders->closedSince(self::at('2000-01-01T00:00:00Z')));
        self::assertNull($orders->order(self::B));
        self::assertNull($orders->order('not an id'));
        self::assertSame(['inventory.order.created ' . self::A], $announced(), 'it needs a look: its mail stays');
    }

    /** @param Closure(): array{Orders, Inventory, Closure(): list<string>} $adapter */
    #[DataProvider('adapters')]
    public function testTheOpenOnesAndTheClosedOnes(Closure $adapter): void
    {
        [$orders, , $announced] = $adapter();
        $older = self::order(self::A, '2026-12-01', 'm1');
        $newer = self::order(self::B, '2026-12-02', 'm2');
        $orders->save($older, 'created');
        $orders->save($newer, 'created');
        self::assertSame([self::B, self::A], self::ids($orders->open()));

        $kept = $orders->order(self::A);
        self::assertNotNull($kept);
        self::assertSame([], $kept->mailsToSettle(), 'each mail is settled once');
        $closed = $kept->closed(OrderStatus::Canceled, self::at('2026-12-14T10:00:00Z'));
        self::assertInstanceOf(Order::class, $closed);
        $orders->save($closed, 'closed');

        self::assertSame([self::B], self::ids($orders->open()));
        self::assertSame([self::A], self::ids($orders->closedSince(self::at('2026-12-14T10:00:00Z'))));
        self::assertSame([], $orders->closedSince(self::at('2026-12-14T10:00:01Z')));
        self::assertSame(
            [
                'inventory.order.created ' . self::A,
                'inventory.orderMail.settled m1',
                'inventory.order.created ' . self::B,
                'inventory.orderMail.settled m2',
                'inventory.order.closed ' . self::A,
            ],
            $announced(),
        );
    }

    /** @param Closure(): array{Orders, Inventory, Closure(): list<string>} $adapter */
    #[DataProvider('adapters')]
    public function testAStrayIsMerged(Closure $adapter): void
    {
        [$orders, , $announced] = $adapter();
        $order = self::order(self::A, '2026-12-01', 'm1');
        $stray = self::order(self::B, '2026-12-02', 'm2');
        $orders->save($order, 'created');
        $orders->save($stray, 'created');

        [$keptStray, $kept] = [$orders->order(self::B), $orders->order(self::A)];
        self::assertNotNull($kept);
        self::assertNotNull($keptStray);
        $orders->merge($kept->with($keptStray, self::at('2026-12-14T10:00:00Z')), $keptStray);

        self::assertNull($orders->order(self::B));
        self::assertCount(2, $orders->order(self::A)->mails ?? []);
        self::assertSame(
            ['inventory.order.merged ' . self::B, 'inventory.order.updated ' . self::A],
            array_slice($announced(), 4),
        );
    }

    /** @param Closure(): array{Orders, Inventory, Closure(): list<string>} $adapter */
    #[DataProvider('adapters')]
    public function testWhatStaysIsPutAwayInOneGo(Closure $adapter): void
    {
        [$orders, $inventory, $announced] = $adapter();
        $now = self::at('2026-12-14T10:00:00Z');
        $order = self::order(self::A, '2026-12-01', 'm1');
        $orders->save($order, 'created');
        $done = $order->putAway([0], self::P, false, $now);
        self::assertInstanceOf(Order::class, $done);
        $purchase = new Purchase(
            self::P,
            new PurchaseFacts('Bike Shop', null, null, self::day('2026-12-01'), null, null),
            $now,
            $now,
        );

        $orders->putAway($done, $purchase, [self::item($now)]);

        self::assertEquals($purchase, $inventory->purchase(self::P));
        self::assertSame(self::P, $inventory->item(self::I)?->purchaseId);
        $kept = $orders->order(self::A);
        self::assertSame(OrderStatus::PutAway, $kept?->status());
        self::assertSame(self::P, $kept->purchaseId);
        self::assertContains('inventory.purchase.created ' . self::P, $announced());
        self::assertContains('inventory.order.closed ' . self::A, $announced());
        self::assertContains('inventory.orderMail.settled m1', $announced());
    }

    /** @param Closure(): array{Orders, Inventory, Closure(): list<string>} $adapter */
    #[DataProvider('adapters')]
    public function testANotificationIsKeptAsSent(Closure $adapter): void
    {
        [$orders] = $adapter();
        $order = self::order(self::A, '2026-12-01', 'm1');
        $orders->save($order, 'created');

        $orders->notify($order, new Notification('order:a:late', 'Late', null, '/orders/a', Urgency::Normal));
        // as read before the first one: neither is lost
        $orders->notify($order, new Notification('order:a:pickup', 'Pick up', null, '/orders/a', Urgency::Normal));

        $kept = $orders->order(self::A);
        self::assertSame(['order:a:late', 'order:a:pickup'], $kept?->notified);
        self::assertTrue($kept->isOpen());
    }

    /** @param Closure(): array{Orders, Inventory, Closure(): list<string>} $adapter */
    #[DataProvider('adapters')]
    public function testSinceWhenTheMailsAreNotReadIsKept(Closure $adapter): void
    {
        [$orders] = $adapter();
        self::assertNull($orders->readingStop());
        $stop = new ReadingStop(self::at('2026-12-14T10:00:00.123456Z'));

        $orders->keepReadingStop($stop);
        self::assertEquals($stop, $orders->readingStop());

        $tell = new Notification('order-mails:credit', 'Not read', null, '/orders', Urgency::Normal);
        $orders->keepReadingStop($stop->told($tell), $tell);
        self::assertEquals(new ReadingStop($stop->since, 'order-mails:credit'), $orders->readingStop());

        $orders->readingGoesOn();
        self::assertNull($orders->readingStop());
    }

    public function testThatTheMailsAreNotReadIsAnnouncedWithIt(): void
    {
        [$orders, , $announced] = self::postgres();
        $stop = new ReadingStop(self::at('2026-12-14T10:00:00Z'));

        $orders->keepReadingStop($stop);
        self::assertSame([], $announced());

        $orders->keepReadingStop($stop, new Notification('a', 'Not read', null, '/orders', Urgency::Normal));
        self::assertSame(['inventory.notification.requested order-mails'], $announced());
    }

    /** @param Closure(): array{Orders, Inventory, Closure(): list<string>} $adapter */
    #[DataProvider('adapters')]
    public function testAMailWaitsUntilItIsRead(Closure $adapter): void
    {
        [$orders] = $adapter();
        $now = self::at('2026-12-14T10:00:00Z');
        $second = self::mail('m2', '2026-12-12T10:00:00Z');
        $first = self::mail('m1', '2026-12-11T10:00:00Z');

        self::assertTrue($orders->addMail($second));
        self::assertTrue($orders->addMail($first));
        self::assertFalse($orders->addMail($first), 'given before');
        self::assertEquals([$first, $second], $orders->mailsToRead($now, 10), 'the oldest first, as given');
        self::assertCount(1, $orders->mailsToRead($now, 1));

        $later = $first->later($now);
        self::assertNotNull($later);
        $orders->readLater($later);
        self::assertEquals([$second], $orders->mailsToRead($now, 10));
        self::assertEquals([$later, $second], $orders->mailsToRead($now->modify('+10 minutes'), 10));
        self::assertSame(2, $orders->mailsWaiting());

        $orders->mailRead($second);
        $orders->save(self::order(self::A, '2026-12-01', 'm1'), 'created', $later);
        self::assertSame(0, $orders->mailsWaiting());
        self::assertSame([], $orders->mailsToRead($now->modify('+1 day'), 10));
        self::assertFalse($orders->addMail($second), 'read before');
    }

    public function testNothingOfAPutAwayIsKeptWhenAPartOfItFails(): void
    {
        [$orders, $inventory] = self::postgres();
        $now = self::at('2026-12-14T10:00:00Z');
        $order = self::order(self::A, '2026-12-01', 'm1');
        $orders->save($order, 'created');
        $done = $order->putAway([0], self::P, false, $now);
        self::assertInstanceOf(Order::class, $done);
        $facts = new PurchaseFacts('Bike Shop', null, null, self::day('2026-12-01'), null, null);

        try {
            // the item's category is not there: refused after the purchase was written
            $orders->putAway($done, new Purchase(self::P, $facts, $now, $now), [self::item($now, self::B)]);
            self::fail('It was kept');
        } catch (RuntimeException) {
            self::assertNull($inventory->purchase(self::P));
            self::assertTrue($orders->order(self::A)?->isOpen());
        }
    }

    /** @return array{Orders, Inventory, Closure(): list<string>} */
    private static function postgres(): array
    {
        $url = getenv('TEST_DATABASE_URL');
        if (!is_string($url) || $url === '') {
            self::markTestSkipped('No PostgreSQL: set TEST_DATABASE_URL');
        }
        $pdo = Connection::fromUrl($url);
        $pdo->exec('DROP SCHEMA IF EXISTS contract_orders CASCADE');
        $pdo->exec('CREATE SCHEMA contract_orders');
        $pdo->exec('SET search_path TO contract_orders');
        new Migrations($pdo, dirname(__DIR__, 2) . '/migrations')->run();
        self::$pdo = $pdo;
        $events = new EventRecorder(new PdoOutbox($pdo), 'inventory');
        $inventory = new PostgresInventory(
            $pdo,
            $events,
            new DateTimeZone('Europe/Budapest'),
            new SiteCopies(new Database($pdo)),
        );

        return [new PostgresOrders($pdo, $events, $inventory), $inventory, static function () use ($pdo): array {
            $rows = $pdo->query(
                "SELECT type, event FROM outbox WHERE type NOT LIKE 'inventory.searchDocument.%' ORDER BY ctid",
            );
            $announced = [];
            foreach ($rows === false ? [] : $rows->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $event = is_array($row) && is_string($row['event'] ?? null) ? json_decode($row['event'], true) : null;
                if (is_array($event) && is_string($event['subject'] ?? null) && is_string($row['type'] ?? null)) {
                    $announced[] = "{$row['type']} {$event['subject']}";
                }
            }

            return $announced;
        }];
    }

    private static function order(string $id, string $orderedOn, string $mail): Order
    {
        $at = self::at("{$orderedOn}T10:00:00Z");

        return new Order(
            $id,
            'Bike Shop',
            null,
            self::day($orderedOn),
            lines: [new OrderLine('Pedals')],
            mails: [new OrderMail($mail, 'Your order', 'Bike Shop', OrderMailKind::Ordered, $at)],
            createdAt: $at,
            updatedAt: $at,
        );
    }

    private static function mail(string $id, string $receivedAt): WaitingMail
    {
        return new WaitingMail(
            $id,
            'Bike Shop',
            'post@shop.example',
            'Rendelésed – úton',
            "Szia!\nA csomag \"úton\" van.",
            ['invoice.pdf'],
            self::at($receivedAt),
            0,
            self::at('2026-12-14T10:00:00Z'),
        );
    }

    private static function item(DateTimeImmutable $now, ?string $category = null): Item
    {
        $name = ItemName::from('Trail pedals');
        $facts = $name instanceof ItemName ? ItemFacts::from(
            $name,
            null,
            null,
            null,
            null,
            1,
            null,
            Acquisition::Bought,
            null,
            null,
            null,
            null,
            null,
            null,
            null,
        ) : null;

        return $facts instanceof ItemFacts
            ? Item::add(self::I, $facts, $category, self::P, $now)
            : throw new LogicException('No item');
    }

    /**
     * @param list<Order> $orders
     * @return list<string>
     */
    private static function ids(array $orders): array
    {
        return array_map(static fn (Order $o): string => $o->id, $orders);
    }

    private static function day(string $iso): Day
    {
        return Day::from($iso) ?? throw new LogicException("No day: $iso");
    }

    private static function at(string $moment): DateTimeImmutable
    {
        return new DateTimeImmutable($moment, new DateTimeZone('UTC'));
    }

    private static function money(string $amount): Money
    {
        $currency = Currency::from('HUF');
        $money = $currency instanceof Currency ? Money::from($amount, $currency, []) : null;

        return $money instanceof Money ? $money : throw new LogicException("No amount: $amount");
    }
}
