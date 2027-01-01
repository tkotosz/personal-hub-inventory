<?php

declare(strict_types=1);

namespace App\Tests\EndToEnd;

use App\Tests\Support\Found;
use App\Tests\TestContainer;
use PHPUnit\Framework\TestCase;
use Turnout\Kernel;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;

/** End to end: a kit written and read back over GraphQL, through the booted kernel. */
final class KitsTest extends TestCase
{
    public function testAKitInTheSchemasShape(): void
    {
        $kernel = TestContainer::kernel();
        self::ask($kernel, 'mutation { createItem(input: { name: "Tent", brand: "Nordal", about: "Dry", '
            . 'weight: { grams: 1240, from: MAKER }, officialLink: "https://tents.example/one" }) { item { id } } }');
        $tent = '01a27107-0000-7000-8000-000000000001';
        $saved = self::ask($kernel, 'mutation { saveKit(input: { name: "Weekend", '
            . 'facts: [{ name: "Nights", value: "2" }], bags: [{ name: "Seat pack", liters: 11.5 }], '
            . "groups: [{ name: \"Sleeping\", lines: [{ itemId: \"$tent\", bag: \"Seat pack\" }, "
            . '{ name: "Pad", isWorn: true, note: "Old" }] }] }) { userErrors { code } '
            . 'kit { version name facts { name value } variants describes { id } '
            . 'sums { variant things carriedGrams wornGrams carriedNotWeighed wornNotWeighed } '
            . 'bags { name liters item { id } sums { carriedGrams } } groups { name sums { things } lines { '
            . 'name brand weight { grams from } quantity bag isWorn isTaken note '
            . 'item { about officialLink { url } kits { name } } } } } } }');

        self::assertSame(['data' => ['saveKit' => ['userErrors' => [], 'kit' => [
            'version' => 1,
            'name' => 'Weekend',
            'facts' => [['name' => 'Nights', 'value' => '2']],
            'variants' => [],
            'describes' => null,
            'sums' => [[
                'variant' => null,
                'things' => 2,
                'carriedGrams' => 1240,
                'wornGrams' => 0,
                'carriedNotWeighed' => 0,
                'wornNotWeighed' => 1,
            ]],
            'bags' => [[
                'name' => 'Seat pack',
                'liters' => 11.5,
                'item' => null,
                'sums' => [['carriedGrams' => 1240]],
            ]],
            'groups' => [['name' => 'Sleeping', 'sums' => [['things' => 2]], 'lines' => [
                [
                    'name' => 'Tent',
                    'brand' => 'Nordal',
                    'weight' => ['grams' => 1240, 'from' => 'MAKER'],
                    'quantity' => 1,
                    'bag' => 'Seat pack',
                    'isWorn' => false,
                    'isTaken' => true,
                    'note' => null,
                    'item' => [
                        'about' => 'Dry',
                        'officialLink' => ['url' => 'https://tents.example/one'],
                        'kits' => [['name' => 'Weekend']],
                    ],
                ],
                [
                    'name' => 'Pad',
                    'brand' => null,
                    'weight' => null,
                    'quantity' => 1,
                    'bag' => null,
                    'isWorn' => true,
                    'isTaken' => true,
                    'note' => 'Old',
                    'item' => null,
                ],
            ]]],
        ]]]], $saved);
        self::assertSame(
            ['data' => ['inventoryKits' => [['name' => 'Weekend']], 'inventoryKit' => null]],
            self::ask($kernel, '{ inventoryKits { name } inventoryKit(id: "none") { name } }'),
        );
    }

    public function testWhatVisitorsSeeOfAnItem(): void
    {
        $kernel = TestContainer::kernel();
        $ask = static fn (string $query): mixed => Found::at(self::ask($kernel, $query), 'data');
        $made = $ask('mutation { createItem(input: { name: "Tent" }) { item { id } } }');
        $tent = Found::text($made, 'createItem', 'item', 'id');
        $photo = Found::text($ask("mutation { addItemFile(input: { itemId: \"$tent\", fileId: \"f1\", role: PHOTO, "
            . 'path: "inventory/a.jpg", name: "a.jpg" }) { entry { id } } }'), 'addItemFile', 'entry', 'id');
        foreach (['false', 'true'] as $isPrivate) {
            $ask("mutation { saveKit(input: { name: \"Private $isPrivate\", groups: [{ name: \"All\", "
                . "lines: [{ itemId: \"$tent\", isPrivate: $isPrivate }] }] }) { kit { id } } }");
        }

        self::assertSame(
            ['chooseSitePhoto' => ['item' => ['sitePhoto' => ['file' => ['name' => 'a.jpg']]], 'userErrors' => []]],
            $ask("mutation { chooseSitePhoto(itemId: \"$tent\", entryId: \"$photo\") "
                . '{ item { sitePhoto { file { name } } } userErrors { code } } }'),
        );
        self::assertSame(['inventoryKits' => [
            ['name' => 'Private false', 'privateElsewhere' => [['name' => 'Tent', 'sitePhoto' => ['id' => $photo]]]],
            ['name' => 'Private true', 'privateElsewhere' => []],
        ]], $ask('{ inventoryKits { name privateElsewhere { name sitePhoto { id } } } }'));
    }

    private static function ask(Kernel $kernel, string $query): mixed
    {
        return Responses::json($kernel->handle(Requests::json('/graphql/admin', ['query' => $query])));
    }
}
