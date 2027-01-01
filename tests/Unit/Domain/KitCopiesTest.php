<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\Entry;
use App\Domain\Item;
use App\Domain\ItemStatus;
use App\Domain\Kit;
use App\Domain\KitBag;
use App\Domain\KitCopies;
use App\Domain\KitCopy;
use App\Domain\KitFact;
use App\Domain\KitGroup;
use App\Domain\KitLine;
use App\Tests\Support\Found;
use App\Tests\Support\InventedKits;
use PHPUnit\Framework\TestCase;

use function Safe\json_encode;

/** Every field visitors of the owner's site get is listed here: one that is added has to be added here, on purpose. */
final class KitCopiesTest extends TestCase
{
    private const array WEIGHT = ['weight.grams', 'weight.from'];
    private const array SUMS = [
        'sums.variant', 'sums.carriedGrams', 'sums.wornGrams', 'sums.carriedNotWeighed', 'sums.wornNotWeighed',
    ];
    private const array KIT = ['name', 'text', 'facts.name', 'facts.value', 'variants', ...self::SUMS];
    private const array LINE = [
        'name', 'brand', 'model', 'part', 'about', 'quantity', ...self::WEIGHT, 'bag', 'variant', 'isWorn',
        'officialLink', 'picture', 'kitSlug',
    ];
    private const array BAG = ['name', 'liters', ...self::SUMS];
    private const array PHOTO = ['title', 'width', 'height', 'picture', 'outlines.bag', 'outlines.path'];
    private const array DESCRIBES = [
        'name', 'brand', 'model', ...self::WEIGHT, 'about', 'officialLink', 'picture', 'packedIn.slug', 'packedIn.name',
    ];

    public function testTheFieldsOfAKitAndNoOther(): void
    {
        self::assertSame(self::sorted([
            ...self::KIT,
            'describes',
            'groups.name',
            ...self::within('groups', self::SUMS),
            ...self::within('groups.lines', self::LINE),
            ...self::within('bags', self::BAG),
            ...self::within('photos', self::PHOTO),
        ]), self::fields(self::weekend()->content));
        self::assertSame(self::sorted([
            ...self::KIT,
            ...self::within('describes', self::DESCRIBES),
            'groups.name',
            ...self::within('groups', self::SUMS),
            ...self::within('groups.lines', self::LINE),
            'bags',
            'photos',
        ]), self::fields(self::bike()->content));
    }

    public function testNothingPrivateIsInIt(): void
    {
        foreach ([self::weekend(), self::bike()] as $copy) {
            $said = json_encode($copy->content);

            self::assertStringNotContainsString('secret', $said);
            self::assertStringNotContainsString('01a27107', $said, 'no id of the hub');
            self::assertStringNotContainsString('98765', $said, 'no price');
            self::assertDoesNotMatchRegularExpression('/20\d\d-\d\d/', $said, 'no day');
        }
    }

    public function testPrivateThingsAreNotSpokenOf(): void
    {
        $content = self::weekend()->content;

        // no group and no bag that only has private things, and no number that counts them
        self::assertSame(['Sleeping', 'Clothes'], Found::texts($content['groups'], 'name'));
        self::assertSame(['Seat pack', 'Basket'], Found::texts($content['bags'], 'name'));
        self::assertSame(['Seat pack'], Found::texts(Found::at($content, 'photos', 0, 'outlines'), 'bag'));
        self::assertSame([
            'variant' => 'Summer',
            'carriedGrams' => 890,
            'wornGrams' => 96,
            'carriedNotWeighed' => 1,
            'wornNotWeighed' => 0,
        ], Found::at($content, 'sums', 0));
    }

    public function testWhatIsGoneIsNotInIt(): void
    {
        $tent = self::items()[InventedKits::id('1')];
        $sold = $tent->gone(
            ItemStatus::Sold,
            InventedKits::day('2026-12-01'),
            null,
            InventedKits::at(),
        );
        self::assertInstanceOf(Item::class, $sold);
        $deleted = $tent->delete(InventedKits::at());
        self::assertInstanceOf(Item::class, $deleted);

        foreach ([$sold, $deleted, null] as $gone) {
            $items = array_filter([...self::items(), $tent->id => $gone]);
            $content = self::copy(self::kits()[0], $items)->content;

            self::assertSame(['Clothes'], Found::texts($content['groups'], 'name'));
            self::assertSame(0, Found::at($content, 'sums', 0, 'carriedGrams'));
        }
    }

    public function testAKitWithNothingToShowHasNoCopy(): void
    {
        [$weekend, $bike] = self::kits();
        $private = InventedKits::kit('c', 'Mine', [new KitGroup('All', [new KitLine(null, 'Pills', isPrivate: true)])]);
        $items = self::items();
        $copies = new KitCopies([], $items, []);

        self::assertNull($copies->of($private, [], 'key'));
        self::assertTrue($copies->hasAny($weekend));
        self::assertTrue($copies->hasAny($bike));
        unset($items[InventedKits::id('2')]);
        self::assertFalse(new KitCopies([], $items, [])->hasAny($bike), 'the bike itself is gone');
    }

    public function testABagThatIsGoneOrPrivateItselfIsNotNamed(): void
    {
        $item = InventedKits::item('3', 'Roll');
        $line = new KitLine(null, 'Spoon', bag: 'Roll');
        $bags = [new KitBag('Roll', null, $item->id)];
        $there = InventedKits::kit('c', 'Mine', [new KitGroup('All', [$line])], $bags);
        $private = InventedKits::kit('c', 'Mine', [
            new KitGroup('All', [$line, new KitLine($item->id, isPrivate: true)]),
        ], $bags);

        self::assertSame(['Roll', 1], self::bagIn($there, [$item->id => $item]));
        self::assertSame([null, 0], self::bagIn($there, []));
        self::assertSame([null, 0], self::bagIn($private, [$item->id => $item]));
    }

    public function testABagAndAVariantWithOnlyPrivateAndGoneThingsAreNotNamed(): void
    {
        $sold = InventedKits::item('3', 'Cream')
            ->gone(ItemStatus::Sold, InventedKits::day('2026-12-01'), null, InventedKits::at());
        self::assertInstanceOf(Item::class, $sold);
        $path = 'M1 1L9 9Z';
        $kit = InventedKits::kit('c', 'Mine', [new KitGroup('All', [
            new KitLine(null, 'Spoon', bag: 'Roll', variant: 'Well'),
            new KitLine(null, 'Pills', bag: 'Pouch', variant: 'Ill', isPrivate: true),
            new KitLine($sold->id, bag: 'Pouch', variant: 'Ill'),
        ])], [new KitBag('Roll'), new KitBag('Pouch'), new KitBag('Empty')], [
            InventedKits::photo('f1', ['Roll' => $path, 'Pouch' => $path], 'Left'),
        ], ['Well', 'Ill', 'Unused']);

        foreach ([[$sold->id => $sold], []] as $items) {
            $content = new KitCopies([], $items, [])->of($kit, [], 'key')->content ?? [];

            self::assertSame(['Roll', 'Empty'], Found::texts(Found::at($content, 'bags'), 'name'));
            self::assertSame(['Roll'], Found::texts(Found::at($content, 'photos', 0, 'outlines'), 'bag'));
            self::assertSame(['Well', 'Unused'], Found::at($content, 'variants'));
            self::assertSame(['Well', 'Unused'], Found::texts(Found::at($content, 'sums'), 'variant'));
            self::assertSame(['Well', 'Unused'], Found::texts(Found::at($content, 'bags', 0, 'sums'), 'variant'));
        }
    }

    public function testABagInWordsIsNotNamedWhenALineOfItsNameIsPrivate(): void
    {
        $box = InventedKits::item('3', 'Pill box');
        $path = 'M1 1L9 9Z';
        foreach (
            [
                'in other letters' => new KitLine(null, 'PÍLL  box', isPrivate: true),
                'an item' => new KitLine($box->id, isPrivate: true),
            ] as $case => $private
        ) {
            $kit = InventedKits::kit('c', 'Mine', [
                new KitGroup('All', [new KitLine(null, 'Plaster', bag: 'Pill box'), $private]),
            ], [new KitBag('Pill box'), new KitBag('Roll')], [
                InventedKits::photo('f1', ['Pill box' => $path, 'Roll' => $path]),
            ]);
            $content = new KitCopies([], [$box->id => $box], [])->of($kit, [], 'key')->content ?? [];

            self::assertStringNotContainsStringIgnoringCase('pill', json_encode($content), $case);
            self::assertSame(['Plaster'], Found::texts(Found::at($content, 'groups', 0, 'lines'), 'name'), $case);
            self::assertSame(['Roll'], Found::texts(Found::at($content, 'bags'), 'name'), $case);
            self::assertSame(['Roll'], Found::texts(Found::at($content, 'photos', 0, 'outlines'), 'bag'), $case);
        }
    }

    public function testABagInWordsKeepsItsNameWhenAnItemOfThatNameIsGone(): void
    {
        $sold = InventedKits::item('3', 'Roll')
            ->gone(ItemStatus::Sold, InventedKits::day('2026-12-01'), null, InventedKits::at());
        self::assertInstanceOf(Item::class, $sold);
        $kit = InventedKits::kit('c', 'Mine', [
            new KitGroup('All', [new KitLine(null, 'Spoon', bag: 'Roll'), new KitLine($sold->id)]),
        ], [new KitBag('Roll')]);

        self::assertSame(['Roll', 1], self::bagIn($kit, [$sold->id => $sold]));
    }

    public function testOnlyThePhotoThatWasChosenIsAPicture(): void
    {
        $tent = InventedKits::item('1', 'Tent');
        $kit = InventedKits::kit('c', 'Mine', [new KitGroup('All', [new KitLine($tent->id)])]);
        foreach ([[null, []], ['e3', ['f1']], ['e4', ['f2']], ['e1', []], ['e9', []]] as [$chosen, $files]) {
            $item = $tent->withSitePhoto($chosen === null ? null : InventedKits::id($chosen), InventedKits::at());
            $copy = new KitCopies([], [$tent->id => $item], self::entries())->of($kit, [], 'key');

            self::assertSame($files, array_values($copy->pictures ?? []), $chosen ?? 'none');
        }
    }

    public function testAnOfficialPageWithAPasswordFromBeforeIsNotGiven(): void
    {
        $tent = InventedKits::item('1', 'Tent')->withOfficialLink(InventedKits::id('e1'));
        $kit = InventedKits::kit('c', 'Mine', [new KitGroup('All', [new KitLine($tent->id)])]);
        $entries = [$tent->id => [InventedKits::link('e1', $tent->id, 'https://anna:secret@tents.example/one')]];

        $content = new KitCopies([], [$tent->id => $tent], $entries)->of($kit, [], 'key')->content ?? [];

        self::assertNull(Found::at($content, 'groups', 0, 'lines', 0, 'officialLink'));
    }

    public function testTheItemsShownAreThoseVisitorsCanReadOf(): void
    {
        $items = [];
        foreach (['1' => 'Tent', '2' => 'Bike', '3' => 'Roll', '4' => 'Pouch', '5' => 'Lock'] as $id => $name) {
            $item = InventedKits::item((string) $id, $name);
            $items[$item->id] = $item;
        }
        [$tent, $bike, $roll, $pouch, $lock] = array_keys($items);
        $kit = InventedKits::kit('c', 'Mine', [new KitGroup('All', [
            new KitLine($tent, part: 'poles'),
            new KitLine($tent, part: 'pegs', isPrivate: true),
            new KitLine($lock, isPrivate: true),
            new KitLine($pouch, isPrivate: true),
            new KitLine(null, 'Cup'),
        ])], [new KitBag('Roll', null, $roll), new KitBag('Pouch', null, $pouch)], describes: $bike);

        self::assertSame([$bike, $roll, $tent], new KitCopies([], $items, [])->itemsShown($kit));
        unset($items[$roll]);
        self::assertSame([$bike, $tent], new KitCopies([], $items, [])->itemsShown($kit));
        unset($items[$bike]);
        self::assertSame([], new KitCopies([], $items, [])->itemsShown($kit), 'nothing of it is shown');
    }

    public function testPicturesHaveOtherNamesWithAnotherKey(): void
    {
        $kit = self::kits()[0];
        $copies = new KitCopies([], self::items(), self::entries());
        $one = $copies->of($kit, [], 'one')->pictures ?? [];

        self::assertEqualsCanonicalizing(['f2', 'f5'], array_values($one));
        self::assertSame($one, $copies->of($kit, [], 'one')->pictures ?? []);
        self::assertSame([], array_intersect_key($one, $copies->of($kit, [], 'two')->pictures ?? []));
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/D', array_key_first($one) ?? '');
    }

    private static function weekend(): KitCopy
    {
        return self::copy(self::kits()[0], self::items());
    }

    private static function bike(): KitCopy
    {
        return self::copy(self::kits()[1], self::items());
    }

    /** @param array<string, Item> $items */
    private static function copy(Kit $kit, array $items): KitCopy
    {
        $kits = $slugs = [];
        foreach (self::kits() as $each) {
            $kits[$each->id] = $each;
            $slugs[$each->id] = $each->content->name === 'Weekend' ? 'weekend' : 'bike';
        }
        $copy = new KitCopies($kits, $items, self::entries())->of($kit, $slugs, 'key');
        self::assertNotNull($copy);

        return $copy;
    }

    /**
     * @param array<string, Item> $items
     * @return array{mixed, int} the bag of its one line, and how many bags there are
     */
    private static function bagIn(Kit $kit, array $items): array
    {
        $content = new KitCopies([], $items, [])->of($kit, [], 'key')->content ?? [];

        return [Found::at($content, 'groups', 0, 'lines', 0, 'bag'), count(Found::list($content, 'bags'))];
    }

    /** @return array{Kit, Kit} what is taken along for a weekend, and the bike */
    private static function kits(): array
    {
        [$tent, $bike] = [InventedKits::id('1'), InventedKits::id('2')];
        $path = 'M1 1L9 9Z';

        return [
            InventedKits::kit('a', 'Weekend', [
                new KitGroup('Sleeping', [
                    new KitLine(
                        $tent,
                        weight: InventedKits::weight(890),
                        bag: 'Seat pack',
                        part: 'sheets',
                        note: 'secret note',
                    ),
                ]),
                new KitGroup('Clothes', [
                    new KitLine(
                        null,
                        'Socks',
                        'Trekko',
                        'Low',
                        InventedKits::weight(48, 'MAKER'),
                        2,
                        'Basket',
                        variant: 'Summer',
                        isWorn: true,
                        note: 'secret note',
                    ),
                    new KitLine(null, 'Cap'),
                    new KitLine(null, 'secret thing', bag: 'Basket', isPrivate: true),
                    new KitLine($bike, isWorn: true, variant: 'Winter'),
                ]),
                new KitGroup('secret group', [new KitLine(null, 'secret pills', bag: 'secret bag', isPrivate: true)]),
            ], [
                new KitBag('Seat pack', 11.5),
                new KitBag('Basket'),
                new KitBag('secret bag'),
            ], [
                InventedKits::photo('f5', ['Seat pack' => $path, 'secret bag' => $path], 'Left'),
            ], ['Summer', 'Winter'], [new KitFact('Nights', 'Two')], text: 'Light'),
            InventedKits::kit('b', 'Gravel bike', [
                new KitGroup('Wheels', [
                    new KitLine(null, 'Tires', 'Rollo', 'Wide', InventedKits::weight(980, 'MAKER')),
                    new KitLine(null, 'secret lock', isPrivate: true),
                ]),
            ], facts: [new KitFact('Frame', 'Steel')], describes: $bike),
        ];
    }

    /** @return array<string, Item> */
    private static function items(): array
    {
        $tent = InventedKits::item('1', 'Tent', 1240, 'Dry')->withOfficialLink(InventedKits::id('e1'))
            ->withSitePhoto(InventedKits::id('e4'), InventedKits::at());
        $bike = InventedKits::item('2', 'Gravel bike', 9850, 'Goes anywhere');

        return [$tent->id => $tent, $bike->id => $bike];
    }

    /** @return array<string, list<Entry>> */
    private static function entries(): array
    {
        $tent = InventedKits::id('1');
        $note = Entry::note(InventedKits::id('e0'), $tent, InventedKits::at(), 'secret note');
        self::assertInstanceOf(Entry::class, $note);

        return [$tent => [
            $note,
            InventedKits::link('e2', $tent, 'https://secret.example/order'),
            InventedKits::link('e1', $tent, 'https://tents.example/one'),
            InventedKits::picture('e3', $tent, 'f1'),
            InventedKits::picture('e4', $tent, 'f2'),
        ]];
    }

    /**
     * @param array<array-key, mixed> $of
     * @return list<string> the names of all fields, those within others with a dot; an empty list is one itself
     */
    private static function fields(array $of): array
    {
        $fields = [];
        foreach ($of as $name => $value) {
            $inner = is_array($value) ? self::fields($value) : [];
            if (is_int($name)) {
                $fields = [...$fields, ...$inner];
            } else {
                $fields = [...$fields, ...($inner === [] ? [$name] : self::within($name, $inner))];
            }
        }

        // `x` is null or empty in one of a list, and filled in another
        return self::sorted(array_filter(array_unique($fields), static fn (string $field): bool => !array_any(
            $fields,
            static fn (string $other): bool => str_starts_with($other, "$field."),
        )));
    }

    /**
     * @param list<string> $fields
     * @return list<string>
     */
    private static function within(string $name, array $fields): array
    {
        return array_map(static fn (string $field): string => "$name.$field", $fields);
    }

    /**
     * @param array<array-key, string> $fields
     * @return list<string>
     */
    private static function sorted(array $fields): array
    {
        sort($fields);

        return $fields;
    }
}
