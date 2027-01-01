<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http;

use App\Domain\Inventory;
use App\Domain\Kit;
use App\Domain\KitBag;
use App\Domain\KitContent;
use App\Domain\KitFact;
use App\Domain\KitGroup;
use App\Domain\KitLine;
use App\Domain\Kits;
use App\Domain\KitSlug;
use App\Domain\MadePicture;
use App\Domain\SiteKits;
use App\Domain\SitePictures;
use App\Tests\Support\Found;
use App\Tests\Support\InventedKits;
use App\Tests\Support\WholeSchema;
use App\Tests\TestContainer;
use PHPUnit\Framework\TestCase;
use Turnout\Kernel;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;

/** What visitors of the owner's site can ask, answered from copies made for them. */
final class PublicGraphQLTest extends TestCase
{
    public function testAKit(): void
    {
        $kernel = self::site(1, 1);

        $kits = self::ask($kernel, '{ publicKits { slug name describes { name } }'
            . ' none: publicKit(slug: "../etc") { slug } publicKit(slug: "weekend") { slug'
            . ' groups { name lines { name brand weight { grams from } bag kitSlug'
            . ' picture { small large width height } } } photos { title outlines { bag path } } } }');

        self::assertSame([
            ['slug' => 'weekend', 'name' => 'Weekend', 'describes' => null],
            ['slug' => 'bike', 'name' => 'Bike', 'describes' => ['name' => 'Bike']],
        ], $kits['publicKits']);
        self::assertNull($kits['none']);
        $small = Found::text($kits, 'publicKit', 'groups', 0, 'lines', 0, 'picture', 'small');
        self::assertMatchesRegularExpression('~^https://example\.org/gear/[0-9a-f]{32}/small$~D', $small);
        self::assertSame([
            'slug' => 'weekend',
            'groups' => [['name' => 'Group 1', 'lines' => [[
                'name' => 'Bike',
                'brand' => 'Nordal',
                'weight' => ['grams' => 9850, 'from' => 'SCALE'],
                'bag' => 'Bag 1',
                'kitSlug' => 'bike',
                'picture' => [
                    'small' => $small,
                    'large' => str_replace('small', 'large', $small),
                    'width' => 1600,
                    'height' => 1200,
                ],
            ]]]],
            'photos' => [
                ['title' => 'Left', 'outlines' => [['bag' => 'Bag 1', 'path' => 'M1 1L9 9Z']]],
                ['title' => 'Left', 'outlines' => [['bag' => 'Bag 1', 'path' => 'M1 1L9 9Z']]],
            ],
        ], $kits['publicKit']);
    }

    public function testNothingOfTheOwnersSideCanBeAsked(): void
    {
        $kernel = self::site(1, 1);

        foreach (['{ inventoryKits { id } }', 'mutation { takeKitOffSite(id: "x") { kit { id } } }'] as $query) {
            $answer = Responses::json($kernel->handle(Requests::json('/graphql/public', ['query' => $query])));
            self::assertIsArray($answer);
            self::assertArrayNotHasKey('data', $answer);
        }
        self::assertSame(400, $kernel->handle(Requests::json('/graphql/public', ['no' => 'query']))->getStatusCode());
    }

    public function testTheLargestAnswersThereCanBe(): void
    {
        $kernel = self::site(KitContent::MAX_GROUPS, 10);
        $whole = WholeSchema::ofPublic()->selection('PublicKit');

        // everything the schema has: a field without a value where one has to be is an error
        $kits = self::ask($kernel, "{ kit: publicKit(slug: \"weekend\") $whole"
            . " bike: publicKit(slug: \"bike\") $whole }");

        self::assertCount(KitContent::MAX_GROUPS, Found::list($kits, 'kit', 'groups'));
        self::assertCount(10, Found::list($kits, 'kit', 'groups', 29, 'lines'));
        self::assertCount(KitContent::MAX_BAGS, Found::list($kits, 'kit', 'photos', 1, 'outlines'));
        self::assertSame(
            [['slug' => 'weekend', 'name' => 'Weekend']],
            Found::at($kits, 'bike', 'describes', 'packedIn'),
        );
    }

    public function testAPageCanBeAskedAsAWhole(): void
    {
        $schema = WholeSchema::ofPublic();

        // the gateway for visitors refuses what costs more than 5000; a kit has to stay under half of it
        self::assertLessThan(2500, $schema->costOf('PublicKit'));
        self::assertSame(1434, $schema->costOf('PublicKit'));
        // the list with what a card of each needs: the bike with its picture, its facts and the sums
        self::assertSame(20, $schema->sizeOf('Query', 'publicKits'));
        self::assertLessThan(2500, 20 * (1 + $schema->costOf('PublicKitSubject')
            + $schema->sizeOf('PublicKit', 'facts') + $schema->sizeOf('PublicKit', 'sums')));
        // these are words, which cost nothing
        self::assertSame(['PublicKit.variants'], $schema->listsWithoutASize());
        foreach (
            [
                ['facts', KitContent::MAX_FACTS], ['sums', KitContent::MAX_VARIANTS], ['bags', KitContent::MAX_BAGS],
                ['groups', KitContent::MAX_GROUPS], ['photos', KitContent::MAX_PHOTOS],
            ] as [$field, $most]
        ) {
            self::assertSame($most, $schema->sizeOf('PublicKit', $field));
        }
    }

    /** The service with a kit of that many groups on the site, and a bike, all pictures made. */
    private static function site(int $groups, int $lines): Kernel
    {
        $kernel = TestContainer::kernel();
        $container = $kernel->container();
        $photo = InventedKits::picture('e1', InventedKits::id('1'), 'f1');
        $bike = InventedKits::item('1', 'Bike', 9850, 'Goes anywhere')->withSitePhoto($photo->id, InventedKits::at());
        $container->get(Inventory::class)->addItem($bike);
        $container->get(Inventory::class)->addEntry($photo, $bike);
        $container->get(Inventory::class)->chooseSitePhoto($bike);
        $bags = range(1, $groups);
        $outlines = array_fill_keys(array_map(static fn (int $n): string => "Bag $n", $bags), 'M1 1L9 9Z');
        $facts = array_map(static fn (int $n): KitFact => new KitFact("Fact $n", 'Yes'), $bags);
        $variants = $groups === 1 ? [] : ['1', '2', '3', '4', '5', '6'];
        foreach (
            [
                InventedKits::kit('a', 'Weekend', array_map(static fn (int $g): KitGroup => new KitGroup(
                    "Group $g",
                    array_map(static fn (int $l): KitLine => $g + $l === 2
                        ? new KitLine($bike->id, bag: "Bag $g")
                        : new KitLine(null, "Thing $g $l", bag: "Bag $g"), range(1, $lines)),
                ), $bags), array_map(static fn (int $n): KitBag => new KitBag("Bag $n", 1.5), $bags), [
                    InventedKits::photo('f2', $outlines, 'Left'),
                    InventedKits::photo('f3', $outlines, 'Left'),
                ], $variants, $facts, text: 'Light'),
                InventedKits::kit('b', 'Bike', [], facts: $facts, describes: $bike->id),
            ] as $kit
        ) {
            self::put($kernel, $kit);
        }
        $pictures = $container->get(SitePictures::class);
        foreach ($pictures->waiting(9, InventedKits::at()) as $waiting) {
            $pictures->keep($waiting->name, new MadePicture('small', 'large', 1600, 1200));
        }

        return $kernel;
    }

    private static function put(Kernel $kernel, Kit $kit): void
    {
        $kernel->container()->get(Kits::class)->add($kit);
        $slug = KitSlug::suggested($kit->content->name);
        self::assertTrue($kernel->container()->get(SiteKits::class)->putOn($kit->id, $slug, InventedKits::at()));
    }

    /** @return array<array-key, mixed> the data: there are no errors */
    private static function ask(Kernel $kernel, string $query): array
    {
        $answer = Responses::json($kernel->handle(Requests::json('/graphql/public', ['query' => $query])));
        self::assertIsArray($answer);
        self::assertSame(['data'], array_keys($answer));
        self::assertIsArray($answer['data']);

        return $answer['data'];
    }
}
