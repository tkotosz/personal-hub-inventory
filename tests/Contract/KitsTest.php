<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Domain\Kit;
use App\Domain\KitBag;
use App\Domain\KitContent;
use App\Domain\KitFact;
use App\Domain\KitGroup;
use App\Domain\KitLine;
use App\Domain\KitPhoto;
use App\Domain\Kits;
use App\Domain\Weight;
use App\Infrastructure\InMemory\InMemoryInventory;
use App\Infrastructure\InMemory\InMemoryKits;
use App\Infrastructure\Postgres\Connection;
use App\Infrastructure\Postgres\Database;
use App\Infrastructure\Postgres\PostgresKits;
use App\Infrastructure\Postgres\SiteCopies;
use App\Tests\Support\InventedKits;
use Closure;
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
 * A contract test: the same cases for the in-memory kits the application tests use and the PostgreSQL
 * ones the service runs on (as `InventoryTest`), with what each announces.
 */
final class KitsTest extends TestCase
{
    private const string A = '01a27107-0000-7000-8000-00000000000a';
    private const string B = '01a27107-0000-7000-8000-00000000000b';
    private const string I = '01a27107-0000-7000-8000-0000000000ee';
    private const string J = '01a27107-0000-7000-8000-0000000000ef';

    private static ?PDO $pdo = null;

    /** @return iterable<string, array{Closure(): array{Kits, Closure(): list<string>}}> */
    public static function adapters(): iterable
    {
        yield 'in memory' => [static function (): array {
            $inventory = new InMemoryInventory();

            return [new InMemoryKits($inventory), static fn (): array => $inventory->announced];
        }];
        yield 'PostgreSQL' => [self::postgres(...)];
    }

    protected function tearDown(): void
    {
        if (self::$pdo !== null) {
            self::$pdo->exec('DROP SCHEMA IF EXISTS contract_kits CASCADE');
            self::$pdo = null;
        }
    }

    /** @param Closure(): array{Kits, Closure(): list<string>} $adapter */
    #[DataProvider('adapters')]
    public function testAKitIsKeptAsItWas(Closure $adapter): void
    {
        [$kits, $announced] = $adapter();
        $kit = new Kit(self::A, 1, self::content(
            'Weekend',
            'Two nights, “light”.',
            self::J,
            [new KitFact('Frame', 'Steel')],
            ['Summer', 'Winter'],
            [new KitBag('Front basket', 4.0, self::I), new KitBag('On me', 0.5), new KitBag('Seat pack')],
            [
                new KitGroup('Sleeping', [
                    new KitLine(self::I, weight: self::weight(890, 'SCALE'), bag: 'Seat pack', part: 'sheets'),
                    new KitLine(self::I, bag: 'On me', part: 'poles', isWorn: true, note: 'With the pegs'),
                ]),
                new KitGroup('Nothing yet', []),
                new KitGroup('Clothes', [
                    new KitLine(null, 'Socks', 'Trekko', 'Low', self::weight(48, 'MAKER'), 3, variant: 'Summer'),
                    new KitLine(null, 'Pills', isPrivate: true),
                ]),
            ],
            [
                InventedKits::photo('f1', [
                    'Seat pack' => 'M10 10C20 10 30.5 20 30 30L10 30Z',
                    'On me' => 'M1 1L9 9Z',
                ], 'Left'),
                InventedKits::photo('f2'),
            ],
        ), self::at('2026-12-13T10:00:00.123456Z'), self::at('2026-12-13T10:05:00.654321Z'));

        $kits->add($kit);

        self::assertEquals($kit, $kits->kit(self::A));
        self::assertEquals([$kit], $kits->kits());
        self::assertNull($kits->kit(self::B));
        self::assertNull($kits->kit('not an id'));
        self::assertSame(
            ['inventory.kit.created ' . self::A, 'inventory.searchDocument.updated ' . self::A],
            $announced(),
        );
    }

    /** @param Closure(): array{Kits, Closure(): list<string>} $adapter */
    #[DataProvider('adapters')]
    public function testOnlyTheVersionJustBeforeIsWrittenOver(Closure $adapter): void
    {
        [$kits, $announced] = $adapter();
        $first = Kit::start(self::A, self::content('Weekend'), self::at('2026-12-13T10:00:00Z'));
        $kits->add($first);
        $second = $first->changed(self::content('Alps'), self::at('2026-12-14T10:00:00Z'));

        self::assertTrue($kits->save($second));
        self::assertFalse($kits->save($first->changed(self::content('Sea'), self::at('2026-12-15T10:00:00Z'))));
        self::assertEquals($second, $kits->kit(self::A));

        $kits->delete($second);
        self::assertNull($kits->kit(self::A));
        self::assertFalse($kits->save($second->changed(self::content('Sea'), self::at('2026-12-15T10:00:00Z'))));
        self::assertSame([
            'inventory.kit.created ' . self::A,
            'inventory.searchDocument.updated ' . self::A,
            'inventory.kit.updated ' . self::A,
            'inventory.searchDocument.updated ' . self::A,
            'inventory.kit.deleted ' . self::A,
            'inventory.searchDocument.deleted ' . self::A,
        ], $announced());
    }

    /** @param Closure(): array{Kits, Closure(): list<string>} $adapter */
    #[DataProvider('adapters')]
    public function testByNameAndSentAgain(Closure $adapter): void
    {
        [$kits, $announced] = $adapter();
        $at = self::at('2026-12-13T10:00:00Z');
        $kits->add(Kit::start(self::A, self::content('túra'), $at));
        $kits->add(Kit::start(self::B, self::content('Alps'), $at));

        self::assertSame(
            ['Alps', 'túra'],
            array_map(static fn (Kit $k): string => $k->content->name, $kits->kits()),
        );
        self::assertSame(2, $kits->resendDocuments());
        self::assertCount(6, $announced());
    }

    /**
     * @param list<KitFact> $facts
     * @param list<string> $variants
     * @param list<KitBag> $bags
     * @param list<KitGroup> $groups
     * @param list<KitPhoto> $photos
     */
    private static function content(
        string $name,
        ?string $text = null,
        ?string $describes = null,
        array $facts = [],
        array $variants = [],
        array $bags = [],
        array $groups = [],
        array $photos = [],
    ): KitContent {
        $content = KitContent::from($name, $text, $describes, $facts, $variants, $bags, $groups, $photos);

        return $content instanceof KitContent ? $content : throw new LogicException($content->message);
    }

    private static function weight(int $grams, string $from): Weight
    {
        $weight = Weight::from($grams, $from, []);

        return $weight instanceof Weight ? $weight : throw new LogicException($weight->message);
    }

    private static function at(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable($time);
    }

    /** @return array{Kits, Closure(): list<string>} */
    private static function postgres(): array
    {
        $url = getenv('TEST_DATABASE_URL');
        if (!is_string($url) || $url === '') {
            self::markTestSkipped('No PostgreSQL: set TEST_DATABASE_URL');
        }
        $pdo = Connection::fromUrl($url);
        $pdo->exec('DROP SCHEMA IF EXISTS contract_kits CASCADE');
        $pdo->exec('CREATE SCHEMA contract_kits');
        $pdo->exec('SET search_path TO contract_kits');
        new Migrations($pdo, dirname(__DIR__, 2) . '/migrations')->run();
        self::$pdo = $pdo;

        return [
            new PostgresKits(
                $pdo,
                new EventRecorder(new PdoOutbox($pdo), 'inventory'),
                new SiteCopies(new Database($pdo)),
            ),
            static function () use ($pdo): array {
                $rows = $pdo->query('SELECT type, event FROM outbox ORDER BY ctid');
                $announced = [];
                foreach ($rows === false ? [] : $rows->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    if (!is_array($row) || !is_string($row['event'] ?? null)) {
                        continue;
                    }
                    $event = json_decode($row['event'], true);
                    if (is_array($event) && is_string($event['subject'] ?? null) && is_string($row['type'] ?? null)) {
                        $announced[] = "{$row['type']} {$event['subject']}";
                    }
                }

                return $announced;
            },
        ];
    }
}
