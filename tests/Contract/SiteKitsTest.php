<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Domain\Entry;
use App\Domain\Item;
use App\Domain\ItemStatus;
use App\Domain\Kit;
use App\Domain\KitGroup;
use App\Domain\KitLine;
use App\Domain\KitSlug;
use App\Domain\MadePicture;
use App\Domain\PublicKit;
use App\Domain\SitePage;
use App\Domain\WaitingPicture;
use App\Infrastructure\InMemory\InMemoryInventory;
use App\Infrastructure\InMemory\InMemoryKits;
use App\Infrastructure\InMemory\InMemorySiteKits;
use App\Infrastructure\Postgres\Connection;
use App\Infrastructure\Postgres\Database;
use App\Infrastructure\Postgres\PostgresInventory;
use App\Infrastructure\Postgres\PostgresKits;
use App\Infrastructure\Postgres\PostgresPublicKits;
use App\Infrastructure\Postgres\PostgresSiteKits;
use App\Infrastructure\Postgres\SiteCopies;
use App\Tests\Support\Found;
use App\Tests\Support\InventedKits;
use App\Tests\Support\SiteStores;
use Closure;
use DateTimeZone;
use LogicException;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tkotosz\CloudEventsOutbox\EventRecorder;
use Tkotosz\CloudEventsOutbox\Pdo\PdoOutbox;
use Turnout\Database\Migrations;

/**
 * A contract test: the owner's site in memory, as the application tests use it, and in PostgreSQL. Above all, that what
 * visitors read follows every change of a kit and its items at once.
 */
final class SiteKitsTest extends TestCase
{
    private static ?PDO $pdo = null;

    /** @return iterable<string, array{Closure(): SiteStores}> */
    public static function adapters(): iterable
    {
        yield 'in memory' => [static function (): SiteStores {
            $inventory = new InMemoryInventory();
            $kits = new InMemoryKits($inventory);
            $site = new InMemorySiteKits($inventory, $kits);

            return new SiteStores($inventory, $kits, $site, $site);
        }];
        yield 'PostgreSQL' => [self::postgres(...)];
    }

    protected function tearDown(): void
    {
        if (self::$pdo !== null) {
            self::$pdo->exec('DROP SCHEMA IF EXISTS contract_site CASCADE');
            self::$pdo = null;
        }
    }

    /** @param Closure(): SiteStores $adapter */
    #[DataProvider('adapters')]
    public function testAKitIsOnTheSiteFromWhenItIsPutThereUntilItIsTakenOff(Closure $adapter): void
    {
        $stores = $adapter();
        $kit = self::weekend($stores);
        self::assertSame([], self::all($stores));
        self::assertSame([], self::pages($stores));
        self::assertNull($stores->site->slugOf($kit->id));

        self::assertTrue($stores->site->putOn($kit->id, self::slug('weekend'), InventedKits::at()));

        self::assertEquals(
            [$kit->id => new SitePage('weekend', InventedKits::at(), true)],
            self::pages($stores),
        );
        self::assertSame(['weekend'], self::slugs($stores));
        $public = $stores->public->at('weekend');
        self::assertNotNull($public);
        self::assertEquals(self::all($stores)[0], $public);
        self::assertSame('Weekend', $public->content['name']);
        self::assertSame(['Tent', 'Stove'], self::things($stores));

        // put there again: since when it is there stays
        $stores->site->putOn($kit->id, self::slug('weekend'), InventedKits::at('2026-12-20T10:00:00Z'));
        self::assertEquals(InventedKits::at(), self::pages($stores)[$kit->id]->publishedAt);

        $stores->site->takeOff($kit->id);
        self::assertSame([], self::all($stores));
        self::assertNull($stores->public->at('weekend'));
        self::assertSame([], self::pages($stores));
        self::assertSame('weekend', $stores->site->slugOf($kit->id));
    }

    /** @param Closure(): SiteStores $adapter */
    #[DataProvider('adapters')]
    public function testEveryChangeOfAnItemIsThereAtOnce(Closure $adapter): void
    {
        $stores = $adapter();
        $kit = self::weekend($stores);
        $stores->site->putOn($kit->id, self::slug('weekend'), InventedKits::at());
        $tent = self::item($stores, '1');

        $stores->inventory->saveItem(
            $tent->changed(InventedKits::item('1', 'Shelter', 1100)->facts, null, null, InventedKits::at()),
            'updated',
        );
        self::assertSame(['Shelter', 'Stove'], self::things($stores));
        self::assertSame(1175, self::carried($stores));

        $link = InventedKits::link('e1', $tent->id, 'https://tents.example/one');
        $stores->inventory->addEntry($link, self::item($stores, '1')->withOfficialLink($link->id));
        self::assertSame('https://tents.example/one', self::first($stores, 'officialLink'));
        $stores->inventory->removeEntry(
            $link,
            self::item($stores, '1')->withoutEntry($link->id, InventedKits::at()),
            InventedKits::at(),
        );
        self::assertNull(self::first($stores, 'officialLink'));

        $sold = self::item($stores, '1')
            ->gone(ItemStatus::Sold, InventedKits::day('2026-12-01'), null, InventedKits::at());
        $stores->inventory->saveItem(self::right($sold), 'gone');
        self::assertSame(['Stove'], self::things($stores));
        self::assertSame(75, self::carried($stores));
        $stores->inventory->saveItem(
            self::right(self::item($stores, '1')->inUseAgain(InventedKits::at())),
            'updated',
        );
        self::assertSame(['Shelter', 'Stove'], self::things($stores));

        $stores->inventory->saveItem(self::right(self::item($stores, '1')->delete(InventedKits::at())), 'deleted');
        self::assertSame(['Stove'], self::things($stores));
        self::assertSame(1, $stores->inventory->purge(InventedKits::at('2027-02-01T10:00:00Z')));
        self::assertSame(['Stove'], self::things($stores));
    }

    /** @param Closure(): SiteStores $adapter */
    #[DataProvider('adapters')]
    public function testEveryChangeOfAKitIsThereAtOnce(Closure $adapter): void
    {
        $stores = $adapter();
        $kit = self::weekend($stores);
        $stores->site->putOn($kit->id, self::slug('weekend'), InventedKits::at());

        $private = InventedKits::kit('a', 'Mine', [new KitGroup('Kitchen', [
            new KitLine(InventedKits::id('1'), isPrivate: true),
            new KitLine(InventedKits::id('2')),
        ])])->content;
        $changed = $kit->changed($private, InventedKits::at());
        self::assertTrue($stores->kits->save($changed));
        self::assertSame(['Stove'], self::things($stores));

        // nothing of it is left to show: it stays on the site, and comes back by itself
        $stove = self::item($stores, '2');
        $stores->inventory->saveItem(self::right($stove->delete(InventedKits::at())), 'deleted');
        self::assertSame([], self::all($stores));
        self::assertNull($stores->public->at('weekend'));
        self::assertFalse(self::pages($stores)[$kit->id]->isShown);
        $stores->inventory->saveItem($stove, 'restored');
        self::assertSame(['Stove'], self::things($stores));

        $stores->kits->delete($changed);
        self::assertSame([], self::all($stores));
        self::assertSame([], self::pages($stores));
    }

    /** @param Closure(): SiteStores $adapter */
    #[DataProvider('adapters')]
    public function testAnAddressIsOneKitsForGood(Closure $adapter): void
    {
        $stores = $adapter();
        $weekend = self::weekend($stores);
        $other = InventedKits::kit('b', 'Owl Rock', [new KitGroup('Kitchen', [new KitLine(null, 'Spoon')])]);
        $stores->kits->add($other);
        $stores->site->putOn($weekend->id, self::slug('weekend'), InventedKits::at());

        $stores->site->putOn($weekend->id, self::slug('two-nights'), InventedKits::at());
        self::assertSame('two-nights', $stores->public->at('weekend')?->slug);
        self::assertSame('two-nights', $stores->public->at('two-nights')?->slug);
        self::assertTrue($stores->site->isFree(self::slug('weekend'), $weekend->id));
        self::assertFalse($stores->site->isFree(self::slug('weekend'), $other->id));
        self::assertFalse($stores->site->putOn($other->id, self::slug('weekend'), InventedKits::at()));
        self::assertSame(['two-nights'], self::slugs($stores));

        $stores->kits->delete($weekend);
        self::assertNull($stores->public->at('weekend'));
        self::assertFalse($stores->site->putOn($other->id, self::slug('two-nights'), InventedKits::at()));
        self::assertTrue($stores->site->putOn($other->id, self::slug('owl-rock'), InventedKits::at()));
    }

    /** @param Closure(): SiteStores $adapter */
    #[DataProvider('adapters')]
    public function testTheKitsNameEachOther(Closure $adapter): void
    {
        $stores = $adapter();
        $bike = InventedKits::item('3', 'Bike', 9850);
        $stores->inventory->addItem($bike);
        $stores->kits->add(InventedKits::kit('b', 'A bike', [], describes: $bike->id));
        foreach (['c' => 'Zinnia Way', 'd' => 'Élan Ridge'] as $id => $name) {
            $stores->kits->add(InventedKits::kit($id, $name, [new KitGroup('Bike', [new KitLine($bike->id)])]));
        }
        $stores->site->putOn(InventedKits::id('b'), self::slug('bike'), InventedKits::at());
        self::assertSame([], Found::at($stores->public->at('bike')->content ?? null, 'describes', 'packedIn'));

        $stores->site->putOn(InventedKits::id('c'), self::slug('zinnia'), InventedKits::at());
        $stores->site->putOn(InventedKits::id('d'), self::slug('elan'), InventedKits::at());

        self::assertSame(['elan', 'zinnia', 'bike'], self::slugs($stores), 'by name, a bike last');
        self::assertSame(
            [['slug' => 'elan', 'name' => 'Élan Ridge'], ['slug' => 'zinnia', 'name' => 'Zinnia Way']],
            Found::at($stores->public->at('bike')->content ?? null, 'describes', 'packedIn'),
        );
        self::assertSame('bike', self::first($stores, 'kitSlug'));

        $stores->site->takeOff(InventedKits::id('b'));
        self::assertNull(self::first($stores, 'kitSlug'), 'no address of what is not there any more');
    }

    /** @param Closure(): SiteStores $adapter */
    #[DataProvider('adapters')]
    public function testThePicturesAreThoseOfWhatIsOnTheSite(Closure $adapter): void
    {
        $stores = $adapter();
        $kit = self::weekend($stores, ['photo one']);
        $tent = self::item($stores, '1');
        $photo = InventedKits::picture('e1', $tent->id, 'photo of the tent');
        $stores->inventory->addEntry($photo, $tent);
        $stores->inventory->chooseSitePhoto($tent->withSitePhoto($photo->id, InventedKits::at()));
        self::assertSame([], $stores->site->waiting(9, InventedKits::at()));
        $stores->site->putOn($kit->id, self::slug('weekend'), InventedKits::at());
        $names = self::waiting($stores);
        self::assertSame(['photo of the tent', 'photo one'], array_keys($names));
        self::assertCount(1, $stores->site->waiting(1, InventedKits::at()));
        self::assertSame([null, []], [self::first($stores, 'picture'), self::photos($stores)]);
        self::assertNull(self::picture($stores, $names['photo one'], 'small'));

        // made: there with its size
        $bytes = "\0WebP\xFF'\\";
        $stores->site->keep($names['photo one'], new MadePicture($bytes, "large $bytes", 1600, 1200));
        self::assertSame($bytes, self::picture($stores, $names['photo one'], 'small'));
        self::assertSame("large $bytes", self::picture($stores, $names['photo one'], 'large'));
        self::assertNull(self::picture($stores, $names['photo one'], 'width'));
        self::assertNull(self::picture($stores, 'none', 'small'));
        self::assertSame(
            ['name' => $names['photo one'], 'width' => 1600, 'height' => 1200],
            Found::at(self::photos($stores), 0, 'picture'),
        );

        // nothing could be made: again after a day
        $stores->site->giveUp($names['photo of the tent'], InventedKits::at());
        self::assertSame([], $stores->site->waiting(9, InventedKits::at('2026-12-14T09:59:00Z')));
        self::assertCount(1, $stores->site->waiting(9, InventedKits::at('2026-12-14T10:00:00Z')));
        $stores->site->keep($names['photo of the tent'], new MadePicture('small', 'large', 16, 12));
        self::assertSame('small', self::picture($stores, $names['photo of the tent'], 'small'));

        // the tent is gone, and its picture with it
        $stores->inventory->saveItem(self::right($tent->delete(InventedKits::at())), 'deleted');
        self::assertNull(self::picture($stores, $names['photo of the tent'], 'small'));
        self::assertSame($bytes, self::picture($stores, $names['photo one'], 'small'), 'another stays');

        $stores->site->takeOff($kit->id);
        self::assertNull(self::picture($stores, $names['photo one'], 'small'));
        self::assertSame([], self::waiting($stores));
        $stores->site->putOn($kit->id, self::slug('weekend'), InventedKits::at());
        self::assertNotContains($names['photo one'], self::waiting($stores), 'an old address leads nowhere');
        self::assertNull(self::picture($stores, $names['photo one'], 'small'));
    }

    /** @param Closure(): SiteStores $adapter */
    #[DataProvider('adapters')]
    public function testThePhotoChosenIsThereAtOnceAndGoneAtOnce(Closure $adapter): void
    {
        $stores = $adapter();
        $stores->site->putOn(self::weekend($stores)->id, self::slug('weekend'), InventedKits::at());
        $label = InventedKits::picture('e1', InventedKits::id('1'), 'label');
        $lake = InventedKits::picture('e2', InventedKits::id('1'), 'lake');
        foreach ([$label, $lake] as $photo) {
            $stores->inventory->addEntry($photo, self::item($stores, '1'));
        }
        self::assertSame([], self::waiting($stores), 'none was chosen');

        $stores->inventory->chooseSitePhoto(self::item($stores, '1')->withSitePhoto($lake->id, InventedKits::at()));
        ['lake' => $name] = self::waiting($stores);
        $stores->site->keep($name, new MadePicture('small', 'large', 16, 12));
        self::assertSame($name, Found::at(self::first($stores, 'picture'), 'name'));

        $stores->inventory->removeEntry(
            $lake,
            self::item($stores, '1')->withoutEntry($lake->id, InventedKits::at()),
            InventedKits::at(),
        );
        self::assertNull(self::item($stores, '1')->sitePhotoId);
        self::assertNull(self::first($stores, 'picture'));
        self::assertNull(self::picture($stores, $name, 'small'));
        self::assertSame([], self::waiting($stores), 'no other takes its place');
    }

    /** @param Closure(): SiteStores $adapter */
    #[DataProvider('adapters')]
    public function testAChangeThatReadTheItemEarlierLeavesThePhotoAsItIsNow(Closure $adapter): void
    {
        $stores = $adapter();
        $stores->site->putOn(self::weekend($stores)->id, self::slug('weekend'), InventedKits::at());
        $tent = self::item($stores, '1');
        $label = InventedKits::picture('e1', $tent->id, 'label');
        $lake = InventedKits::picture('e2', $tent->id, 'lake');
        $stores->inventory->addEntry($label, $tent);
        $stores->inventory->addEntry($lake, $tent);
        $stores->inventory->chooseSitePhoto($tent->withSitePhoto($label->id, InventedKits::at()));
        $chosen = self::item($stores, '1');
        self::assertSame(['label'], array_keys(self::waiting($stores)));

        $stores->inventory->chooseSitePhoto($chosen->withSitePhoto(null, InventedKits::at()));
        $stores->inventory->saveItem($chosen->touched(InventedKits::at()), 'updated');
        $note = Entry::note(InventedKits::id('e3'), $tent->id, InventedKits::at(), 'Washed');
        self::assertInstanceOf(Entry::class, $note);
        $stores->inventory->addEntry($note, $chosen->touched(InventedKits::at()));
        $touched = $chosen->withoutEntry($note->id, InventedKits::at());
        $stores->inventory->removeEntry($note, $touched, InventedKits::at());
        self::assertNull(self::item($stores, '1')->sitePhotoId);
        self::assertSame([], self::waiting($stores), 'the photo taken away stays away');

        // the other way round: one chosen since stays, and goes with its entry
        $stores->inventory->chooseSitePhoto($tent->withSitePhoto($lake->id, InventedKits::at()));
        $stores->inventory->saveItem($tent->touched(InventedKits::at()), 'updated');
        self::assertSame(['lake'], array_keys(self::waiting($stores)));
        $stores->inventory->removeEntry($lake, $tent->withoutEntry($lake->id, InventedKits::at()), InventedKits::at());
        self::assertNull(self::item($stores, '1')->sitePhotoId);
        self::assertSame([], self::waiting($stores));
    }

    /** @param Closure(): SiteStores $adapter */
    #[DataProvider('adapters')]
    public function testAPhotoChosenForAnItemReadEarlierChangesNothingElseOfIt(Closure $adapter): void
    {
        $stores = $adapter();
        $stores->site->putOn(self::weekend($stores)->id, self::slug('weekend'), InventedKits::at());
        $tent = self::item($stores, '1');
        $photo = InventedKits::picture('e1', $tent->id, 'lake');
        $stores->inventory->addEntry($photo, $tent);
        $sold = $tent->gone(ItemStatus::Sold, InventedKits::day('2026-12-01'), null, InventedKits::at());
        $stores->inventory->saveItem(self::right($sold), 'gone');

        $stores->inventory->chooseSitePhoto($tent->withSitePhoto($photo->id, InventedKits::at()));

        self::assertSame($photo->id, self::item($stores, '1')->sitePhotoId);
        self::assertSame(ItemStatus::Sold, self::item($stores, '1')->status);
        self::assertSame(['Stove'], self::things($stores));
        self::assertSame([], self::waiting($stores));
    }

    /** @param Closure(): SiteStores $adapter */
    #[DataProvider('adapters')]
    public function testAPictureGoesWithTheFileItWasMadeOf(Closure $adapter): void
    {
        $stores = $adapter();
        $kit = self::weekend($stores, ['left', 'right']);
        $stores->site->putOn($kit->id, self::slug('weekend'), InventedKits::at());
        ['left' => $left, 'right' => $right] = self::waiting($stores);
        $stores->site->keep($left, new MadePicture('small', 'large', 16, 12));
        $stores->site->keep($right, new MadePicture('small', 'large', 16, 12));

        $stores->site->forget('another');
        $stores->site->forget('left');

        self::assertNull(self::picture($stores, $left, 'small'));
        self::assertNull(self::picture($stores, $left, 'large'));
        self::assertSame('small', self::picture($stores, $right, 'small'));
        self::assertCount(1, self::photos($stores));
        self::assertSame(['left' => $left], self::waiting($stores), 'to be made again');

        $stores->site->giveUp($left, InventedKits::at());
        $stores->site->forget('left');
        self::assertSame(['left' => $left], self::waiting($stores), 'at once, as it is another file');
    }

    /** As when another version of the service, which knows no site, ran for a while. */
    public function testACopyThatWasLeftBehindIsMadeAnew(): void
    {
        $stores = self::postgres();
        $kit = self::weekend($stores);
        $stores->site->putOn($kit->id, self::slug('weekend'), InventedKits::at());
        self::$pdo?->exec("UPDATE items SET status = 'SOLD' WHERE id = '" . InventedKits::id('1') . "'");
        self::assertSame(['Tent', 'Stove'], self::things($stores));

        $stores->site->renew();

        self::assertSame(['Stove'], self::things($stores));
    }

    /**
     * A tent and a stove for a weekend, not on the site yet.
     *
     * @param list<string> $photos ids of files
     */
    private static function weekend(SiteStores $stores, array $photos = []): Kit
    {
        $stores->inventory->addItem(InventedKits::item('1', 'Tent', 1240));
        $stores->inventory->addItem(InventedKits::item('2', 'Stove', 75));
        $kit = InventedKits::kit('a', 'Weekend', [
            new KitGroup('Sleeping', [new KitLine(InventedKits::id('1'))]),
            new KitGroup('Kitchen', [new KitLine(InventedKits::id('2'))]),
        ], photos: array_map(InventedKits::photo(...), $photos));
        $stores->kits->add($kit);

        return $kit;
    }

    /**
     * @phpstan-impure
     * @return array<string, SitePage>
     */
    private static function pages(SiteStores $stores): array
    {
        return $stores->site->pages();
    }

    /**
     * @phpstan-impure
     * @return list<PublicKit>
     */
    private static function all(SiteStores $stores): array
    {
        return $stores->public->all();
    }

    /** @phpstan-impure */
    private static function picture(SiteStores $stores, string $name, string $size): ?string
    {
        return $stores->public->picture($name, $size);
    }

    private static function item(SiteStores $stores, string $id): Item
    {
        return $stores->inventory->item(InventedKits::id($id)) ?? throw new LogicException("No item $id");
    }

    private static function slug(string $slug): KitSlug
    {
        $made = KitSlug::from($slug);

        return $made instanceof KitSlug ? $made : throw new LogicException($made->message);
    }

    private static function right(mixed $item): Item
    {
        return $item instanceof Item ? $item : throw new LogicException('That did not work');
    }

    /**
     * @phpstan-impure
     * @return list<string>
     */
    private static function slugs(SiteStores $stores): array
    {
        return array_map(static fn (PublicKit $kit): string => $kit->slug, self::all($stores));
    }

    /**
     * @phpstan-impure
     * @return list<string> the names of the things in the first kit visitors see
     */
    private static function things(SiteStores $stores): array
    {
        $things = [];
        foreach (Found::list(self::content($stores), 'groups') as $group) {
            $things = [...$things, ...Found::texts(Found::at($group, 'lines'), 'name')];
        }

        return $things;
    }

    /** @phpstan-impure */
    private static function carried(SiteStores $stores): mixed
    {
        return Found::at(self::content($stores), 'sums', 0, 'carriedGrams');
    }

    /** @phpstan-impure */
    private static function first(SiteStores $stores, string $field): mixed
    {
        return Found::at(self::content($stores), 'groups', 0, 'lines', 0, $field);
    }

    /**
     * @phpstan-impure
     * @return list<mixed>
     */
    private static function photos(SiteStores $stores): array
    {
        return Found::list(self::content($stores), 'photos');
    }

    /** @return array<array-key, mixed> */
    private static function content(SiteStores $stores): array
    {
        return (self::all($stores)[0] ?? throw new LogicException('No kit is there'))->content;
    }

    /**
     * @phpstan-impure
     * @return array<string, string> the names of the pictures, by their files
     */
    private static function waiting(SiteStores $stores): array
    {
        $waiting = $stores->site->waiting(9, InventedKits::at());
        $names = array_combine(
            array_map(static fn (WaitingPicture $p): string => $p->fileId, $waiting),
            array_map(static fn (WaitingPicture $p): string => $p->name, $waiting),
        );
        ksort($names);

        return $names;
    }

    private static function postgres(): SiteStores
    {
        $url = getenv('TEST_DATABASE_URL');
        if (!is_string($url) || $url === '') {
            self::markTestSkipped('No PostgreSQL: set TEST_DATABASE_URL');
        }
        $pdo = Connection::fromUrl($url);
        $pdo->exec('DROP SCHEMA IF EXISTS contract_site CASCADE');
        $pdo->exec('CREATE SCHEMA contract_site');
        $pdo->exec('SET search_path TO contract_site');
        new Migrations($pdo, dirname(__DIR__, 2) . '/migrations')->run();
        self::$pdo = $pdo;
        $events = new EventRecorder(new PdoOutbox($pdo), 'inventory');
        $database = new Database($pdo);
        $copies = new SiteCopies($database);

        return new SiteStores(
            new PostgresInventory($pdo, $events, new DateTimeZone('Europe/London'), $copies),
            new PostgresKits($pdo, $events, $copies),
            new PostgresSiteKits($database, $copies, $events),
            new PostgresPublicKits($database),
        );
    }
}
