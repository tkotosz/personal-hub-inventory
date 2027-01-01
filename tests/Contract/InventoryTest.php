<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Domain\Acquisition;
use App\Domain\Category;
use App\Domain\CategoryName;
use App\Domain\Currency;
use App\Domain\Day;
use App\Domain\DueReminder;
use App\Domain\Entry;
use App\Domain\FileRef;
use App\Domain\FileRole;
use App\Domain\Inventory;
use App\Domain\Item;
use App\Domain\ItemFacts;
use App\Domain\ItemName;
use App\Domain\ItemStatus;
use App\Domain\Money;
use App\Domain\Notification;
use App\Domain\PartialDate;
use App\Domain\Purchase;
use App\Domain\PurchaseFacts;
use App\Domain\PurchaseFile;
use App\Domain\ReminderKind;
use App\Domain\Urgency;
use App\Domain\Weight;
use App\Infrastructure\InMemory\InMemoryInventory;
use App\Infrastructure\Postgres\Connection;
use App\Infrastructure\Postgres\Database;
use App\Infrastructure\Postgres\PostgresInventory;
use App\Infrastructure\Postgres\SiteCopies;
use Closure;
use DateTimeZone;
use LogicException;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;
use Tkotosz\CloudEventsOutbox\EventRecorder;
use Tkotosz\CloudEventsOutbox\Pdo\PdoOutbox;
use Turnout\Database\Migrations;

use function Safe\json_decode;

/**
 * A contract test: the same cases for the in-memory inventory the application tests use and the
 * PostgreSQL one the service runs on. PostgreSQL runs when `TEST_DATABASE_URL` is set (`make test`
 * sets it to its own database): each case in a schema of its own, dropped after it. What a store
 * announces is compared too: the search documents (from the outbox for PostgreSQL).
 */
final class InventoryTest extends TestCase
{
    private const string A = '01a27107-0000-7000-8000-00000000000a';
    private const string B = '01a27107-0000-7000-8000-00000000000b';
    private const string P = '01a27107-0000-7000-8000-0000000000aa';
    private const string C = '01a27107-0000-7000-8000-0000000000cc';

    private static ?PDO $pdo = null;

    /** @return iterable<string, array{Closure(): Inventory}> */
    public static function adapters(): iterable
    {
        yield 'in memory' => [static fn (): InMemoryInventory => new InMemoryInventory()];
        yield 'PostgreSQL' => [static fn (): PostgresInventory => self::postgres()];
    }

    protected function tearDown(): void
    {
        if (self::$pdo !== null) {
            self::$pdo->exec('DROP SCHEMA IF EXISTS contract_test CASCADE');
            self::$pdo = null;
        }
    }

    /** @param Closure(): Inventory $adapter */
    #[DataProvider('adapters')]
    public function testAnItemIsKeptAsItWas(Closure $adapter): void
    {
        $inventory = $adapter();
        $category = new Category(self::C, self::category('Bikepacking'));
        $inventory->saveCategory($category);
        $item = new Item(
            self::A,
            self::facts('Frame bag', price: self::money('34.99', 'EUR'), acquiredOn: '2026-11'),
            self::C,
            null,
            ItemStatus::Returned,
            self::day('2026-12-10'),
            self::money('30.00', 'EUR'),
            self::at('2026-12-13T10:00:00.123456Z'),
            self::at('2026-12-13T10:05:00.654321Z'),
            officialLinkId: self::B,
            sitePhotoId: self::P,
        );

        $inventory->addItem($item);
        $inventory->chooseSitePhoto($item);

        self::assertEquals($item, $inventory->item(self::A));
        self::assertNull($inventory->item(self::B));
        self::assertNull($inventory->item('not an id'));
        self::assertEquals([$item], $inventory->items());
        self::assertEquals([$category], $inventory->categories());
        self::assertStringContainsString('Bikepacking', self::text($inventory, self::A));
    }

    /** @param Closure(): Inventory $adapter */
    #[DataProvider('adapters')]
    public function testAnItemAddedWithItsOfficialPage(Closure $adapter): void
    {
        $inventory = $adapter();
        $page = Entry::link(self::B, self::A, self::at('2026-12-13T10:00:00Z'), 'https://bags.example/x', 'Maker');
        self::assertInstanceOf(Entry::class, $page);
        $item = self::item(self::A, 'Frame bag')->withOfficialLink($page->id);

        $inventory->addItem($item, $page);

        self::assertEquals($item, $inventory->item(self::A));
        self::assertEquals([self::A => [$page]], $inventory->entriesOf([self::A]));
        self::assertStringContainsString('Maker', self::text($inventory, self::A));
        self::assertStringContainsString('Never let water in', self::text($inventory, self::A));
    }

    /** @param Closure(): Inventory $adapter */
    #[DataProvider('adapters')]
    public function testAPurchaseWithItsItems(Closure $adapter): void
    {
        $inventory = $adapter();
        $purchase = self::purchase('bike-shop.example', 'Pedal Partner Kft.');
        $pedals = Item::add(self::A, self::facts('Pedals'), null, self::P, self::at('2026-12-13T10:00:00Z'));
        $chain = Item::add(self::B, self::facts('Chain'), null, self::P, self::at('2026-12-13T10:00:00Z'));

        $inventory->addPurchase($purchase, [$pedals, $chain]);

        self::assertEquals($purchase, $inventory->purchase(self::P));
        self::assertEquals([$purchase], $inventory->purchases());
        self::assertStringContainsString('Pedal Partner Kft.', self::text($inventory, self::B));

        self::forget($inventory);
        $inventory->savePurchase($purchase->changed(
            new PurchaseFacts('bike-shop.example', 'Lumen Outdoor Ltd.', null, self::day('2026-12-02'), null, null),
            self::at('2026-12-14T10:00:00Z'),
        ));
        $documents = self::documents($inventory);
        self::assertStringContainsString('Lumen Outdoor Ltd.', self::words($documents, self::A));
        self::assertStringContainsString('Lumen Outdoor Ltd.', self::words($documents, self::B));

        $file = new PurchaseFile(
            '01a27107-0000-7000-8000-0000000000f1',
            self::P,
            FileRef::restore(
                'f1',
                'inventory/purchases/' . self::P . '/invoice.pdf',
                'invoice.pdf',
                'application/pdf',
                4821,
            ),
            FileRole::Receipt,
            self::at('2026-12-14T10:00:00Z'),
        );
        $inventory->addPurchaseFile($file, $purchase);
        self::assertEquals([self::P => [$file]], $inventory->purchaseFilesOf([self::P]));
        self::assertEquals($file, $inventory->purchaseFile($file->id));

        self::forget($inventory);
        $inventory->deletePurchase($purchase, self::at('2026-12-15T10:00:00Z'));
        self::assertNull($inventory->purchase(self::P));
        self::assertNull($inventory->purchaseFile($file->id));
        self::assertNull($inventory->item(self::A)?->purchaseId);
        self::assertStringNotContainsString('bike-shop', self::text($inventory, self::A));
    }

    /** @param Closure(): Inventory $adapter */
    #[DataProvider('adapters')]
    public function testARenamedCategoryReachesItsItemsDocuments(Closure $adapter): void
    {
        $inventory = $adapter();
        $category = new Category(self::C, self::category('Bike'));
        $inventory->saveCategory($category);
        $inventory->addItem(self::item(self::A, 'Pedals', self::C));

        self::forget($inventory);
        $inventory->saveCategory($category->renamed(self::category('Cycling')));

        $keywords = self::documents($inventory)[self::A]['keywords'] ?? null;
        self::assertIsArray($keywords);
        self::assertSame('Cycling', $keywords[0] ?? null);
        self::assertTrue(self::documents($inventory)[self::A]['described'] ?? null, 'found by meaning too');
        self::assertSame('Cycling', $inventory->category(self::C)?->name->asString());
        $empty = new Category(self::B, self::category('Running'));
        $inventory->saveCategory($empty);
        $inventory->deleteCategory($empty);
        self::assertNull($inventory->category(self::B));
    }

    /** @param Closure(): Inventory $adapter */
    #[DataProvider('adapters')]
    public function testEntriesInOrderAndRemoved(Closure $adapter): void
    {
        $inventory = $adapter();
        $item = Item::add(self::A, self::facts('Road bike'), null, null, self::at('2026-12-13T10:00:00Z'));
        $inventory->addItem($item);
        $note = Entry::note(
            '01a27107-0000-7000-8000-000000000101',
            self::A,
            self::at('2026-12-13T10:00:01Z'),
            'Chain at 3 000 km',
        );
        $link = Entry::link(
            '01a27107-0000-7000-8000-000000000102',
            self::A,
            self::at('2026-12-13T10:00:02Z'),
            'https://manuals.example/roadbike',
            'Manual',
        );
        self::assertInstanceOf(Entry::class, $note);
        self::assertInstanceOf(Entry::class, $link);
        $photo = Entry::file(
            '01a27107-0000-7000-8000-000000000103',
            self::A,
            self::at('2026-12-13T10:00:03Z'),
            FileRef::restore('f1', 'inventory/' . self::A . '/side.jpg', 'side.jpg', 'image/jpeg', 120400),
            FileRole::Photo,
        );

        $inventory->addEntry($note, $item);
        $inventory->addEntry($link, $item);
        $inventory->addEntry($photo, $item);
        $inventory->removeEntry($link, $item, self::at('2026-12-13T10:00:04Z'));

        self::assertEquals([self::A => [$note, $photo], self::B => []], $inventory->entriesOf([self::A, self::B]));
        self::assertEquals($photo, $inventory->entry($photo->id));
        self::assertNull($inventory->entry($link->id));
        self::assertStringContainsString('side.jpg', self::text($inventory, self::A));
    }

    /** @param Closure(): Inventory $adapter */
    #[DataProvider('adapters')]
    public function testAReminderIsKeptOnce(Closure $adapter): void
    {
        $inventory = $adapter();
        $inventory->addItem(self::item(self::A, 'Dishwasher'));

        $reminder = new DueReminder(
            self::A,
            ReminderKind::Warranty,
            self::day('2026-12-31'),
            30,
            new Notification(
                'warranty:' . self::A . ':2026-12-31:30d',
                'Warranty ends',
                null,
                '/inventory/' . self::A,
                Urgency::Normal,
            ),
        );
        self::assertTrue($inventory->remind($reminder));
        self::assertFalse($inventory->remind($reminder));
        self::assertSame(['warranty|2026-12-31|30d'], $inventory->sentReminders(self::A));
    }

    /** @param Closure(): Inventory $adapter */
    #[DataProvider('adapters')]
    public function testDeletedReindexedAndPurged(Closure $adapter): void
    {
        $inventory = $adapter();
        $kept = Item::add(self::B, self::facts('Kept'), null, null, self::at('2026-11-01T10:00:00Z'));
        $deleted = Item::add(self::A, self::facts('Mistake'), null, null, self::at('2026-11-01T10:00:00Z'))
            ->delete(self::at('2026-11-01T10:00:00Z'));
        self::assertInstanceOf(Item::class, $deleted);
        $inventory->addItem($kept);
        $inventory->addItem(self::item(self::A, 'Mistake'));
        $inventory->saveItem($deleted, 'deleted');

        self::assertSame([self::B], array_map(static fn (Item $i): string => $i->id, $inventory->items()));
        self::assertSame([self::A], array_map(static fn (Item $i): string => $i->id, $inventory->deletedItems()));
        $documents = self::documents($inventory);
        self::assertArrayHasKey(self::A, $documents);
        self::assertNull($documents[self::A], 'the deleted item\'s document is deleted');
        self::assertSame(1, $inventory->reindex('r1'));
        self::assertSame(0, $inventory->purge(self::at('2026-11-01T09:00:00Z')));
        self::assertSame(1, $inventory->purge(self::at('2026-12-01T10:00:00Z')));
        self::assertNull($inventory->item(self::A));
    }

    private static function item(string $id, string $name, ?string $categoryId = null): Item
    {
        return Item::add($id, self::facts($name), $categoryId, null, self::at('2026-11-01T10:00:00Z'));
    }

    private static function facts(
        string $name,
        ?Money $price = null,
        ?string $acquiredOn = null,
    ): ItemFacts {
        $made = ItemName::from($name);
        $on = $acquiredOn === null ? null : PartialDate::from($acquiredOn);
        $weight = Weight::from(220, 'SCALE', []);
        $facts = $made instanceof ItemName ? ItemFacts::from(
            $made,
            'Ortlieb',
            'Frame-Pack RC',
            'M, black',
            'OR-2291-55',
            2,
            'garage',
            Acquisition::Gift,
            $on,
            $price,
            self::day('2028-11-20'),
            '2 years',
            self::day('2026-12-20'),
            $weight instanceof Weight ? $weight : null,
            'Never let water in',
        ) : null;

        return $facts instanceof ItemFacts ? $facts : throw new LogicException("$name makes no item");
    }

    private static function purchase(string $shop, ?string $seller): Purchase
    {
        return new Purchase(
            self::P,
            new PurchaseFacts(
                $shop,
                $seller,
                'BS-104422',
                self::day('2026-12-02'),
                self::money('52480', 'HUF'),
                'https://bike-shop.example/orders/104422',
            ),
            self::at('2026-12-13T10:00:00.5Z'),
            self::at('2026-12-13T10:00:00.5Z'),
        );
    }

    private static function category(string $name): CategoryName
    {
        $made = CategoryName::from($name);

        return $made instanceof CategoryName ? $made : throw new LogicException("$name is no category");
    }

    private static function money(string $amount, string $code): Money
    {
        $currency = Currency::from($code);
        $money = $currency instanceof Currency ? Money::from($amount, $currency, []) : null;

        return $money instanceof Money ? $money : throw new LogicException("$amount $code is no amount");
    }

    private static function day(string $iso): Day
    {
        return Day::from($iso) ?? throw new LogicException("$iso is no day");
    }

    private static function at(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable($time);
    }

    /** What the store announced so far is forgotten: the next documents are the change's own. */
    private static function forget(Inventory $inventory): void
    {
        if ($inventory instanceof InMemoryInventory) {
            $inventory->documentLog = [];
        } else {
            self::$pdo?->exec('DELETE FROM outbox');
        }
    }

    /**
     * The last search document announced for each item (null: deleted), from the in-memory log or
     * the outbox.
     *
     * @return array<string, array<string, mixed>|null>
     */
    private static function documents(Inventory $inventory): array
    {
        $documents = [];
        if ($inventory instanceof InMemoryInventory) {
            foreach ($inventory->documentLog as [$id, $data]) {
                $documents[$id] = $data;
            }

            return $documents;
        }
        $pdo = self::$pdo ?? throw new LogicException('No database');
        $rows = $pdo->query(
            "SELECT type, event FROM outbox WHERE type LIKE 'inventory.searchDocument.%' ORDER BY recorded_at",
        );
        foreach ($rows === false ? [] : $rows->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $event = is_array($row) && is_string($row['event'] ?? null) ? json_decode($row['event'], true) : null;
            if (!is_array($event) || !is_string($event['subject'] ?? null)) {
                continue;
            }
            $data = $event['data'] ?? null;
            $documents[$event['subject']] = $row['type'] === 'inventory.searchDocument.updated' && is_array($data)
                ? self::named($data)
                : null;
        }

        return $documents;
    }

    /** The text of the last search document announced for an item ('' when none). */
    private static function text(Inventory $inventory, string $itemId): string
    {
        return self::words(self::documents($inventory), $itemId);
    }

    /** @param array<string, array<string, mixed>|null> $documents */
    private static function words(array $documents, string $itemId): string
    {
        $text = $documents[$itemId]['text'] ?? '';

        return is_string($text) ? $text : '';
    }

    /**
     * @param array<mixed> $values
     * @return array<string, mixed>
     */
    private static function named(array $values): array
    {
        $named = [];
        foreach ($values as $key => $value) {
            $named[(string) $key] = $value;
        }

        return $named;
    }

    private static function postgres(): PostgresInventory
    {
        $url = getenv('TEST_DATABASE_URL');
        if (!is_string($url) || $url === '') {
            self::markTestSkipped('No PostgreSQL: set TEST_DATABASE_URL');
        }
        self::$pdo = Connection::fromUrl($url);
        self::$pdo->exec(
            'DROP SCHEMA IF EXISTS contract_test CASCADE; CREATE SCHEMA contract_test; '
            . 'SET search_path TO contract_test',
        );
        new Migrations(self::$pdo, dirname(__DIR__, 2) . '/migrations')->run();

        return new PostgresInventory(
            self::$pdo,
            new EventRecorder(new PdoOutbox(self::$pdo), 'inventory'),
            new DateTimeZone('Europe/Budapest'),
            new SiteCopies(new Database(self::$pdo)),
        );
    }
}
