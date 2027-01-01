<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Domain\Acquisition;
use App\Domain\Currency;
use App\Domain\Day;
use App\Domain\Entry;
use App\Domain\FileRef;
use App\Domain\FileRole;
use App\Domain\InvalidInput;
use App\Domain\Item;
use App\Domain\ItemFacts;
use App\Domain\ItemName;
use App\Domain\Kit;
use App\Domain\KitBag;
use App\Domain\KitContent;
use App\Domain\KitFact;
use App\Domain\KitGroup;
use App\Domain\KitOutline;
use App\Domain\KitPhoto;
use App\Domain\Money;
use App\Domain\PartialDate;
use App\Domain\Weight;
use LogicException;
use Safe\DateTimeImmutable;

/** Kits and items nobody has. Each text visitors must never read has the word "secret" in it. */
final readonly class InventedKits
{
    /** An id of the hub, which visitors never read either. */
    public static function id(string $last): string
    {
        return '01a27107-5ec0-7000-8000-' . str_pad($last, 12, '0', STR_PAD_LEFT);
    }

    public static function item(string $id, string $name, ?int $grams = 100, ?string $about = null): Item
    {
        $facts = ItemFacts::from(
            self::right(ItemName::from($name)),
            'Nordal',
            "$name One",
            'secret details',
            'secret serial number',
            1,
            'secret place',
            Acquisition::Bought,
            self::right(PartialDate::from('2026-03-04')),
            self::right(Money::from('98765', self::right(Currency::from('EUR')), ['price'])),
            self::day('2028-03-04'),
            'secret warranty',
            self::day('2026-04-04'),
            $grams === null ? null : self::weight($grams),
            $about,
        );

        return Item::add(self::id($id), self::right($facts), null, null, self::at());
    }

    public static function weight(int $grams, string $from = 'SCALE'): Weight
    {
        return self::right(Weight::from($grams, $from, []));
    }

    /** A photo of an item. */
    public static function picture(string $id, string $itemId, string $fileId): Entry
    {
        $file = self::right(FileRef::from($fileId, "inventory/$itemId/secret.jpg", 'secret.jpg', 'image/jpeg', 9));

        return Entry::file(self::id($id), $itemId, self::at(), $file, FileRole::Photo);
    }

    public static function link(string $id, string $itemId, string $url): Entry
    {
        return self::right(Entry::link(self::id($id), $itemId, self::at(), $url, 'secret title'));
    }

    /**
     * A photo of a kit, 800 x 600.
     *
     * @param array<string, string> $outlines paths by bag
     */
    public static function photo(string $fileId, array $outlines = [], ?string $title = null): KitPhoto
    {
        return self::right(KitPhoto::from(
            self::right(FileRef::from($fileId, "inventory/kits/$fileId.jpg", "secret $fileId.jpg", 'image/jpeg', 9)),
            $title,
            800,
            600,
            array_map(
                static fn (string $bag, string $path): KitOutline => self::right(KitOutline::from($bag, $path, [])),
                array_keys($outlines),
                array_values($outlines),
            ),
            [],
        ));
    }

    /**
     * @param list<KitGroup> $groups
     * @param list<KitBag> $bags
     * @param list<KitPhoto> $photos
     * @param list<string> $variants
     * @param list<KitFact> $facts
     */
    public static function kit(
        string $id,
        string $name,
        array $groups,
        array $bags = [],
        array $photos = [],
        array $variants = [],
        array $facts = [],
        ?string $describes = null,
        ?string $text = null,
    ): Kit {
        $content = KitContent::from($name, $text, $describes, $facts, $variants, $bags, $groups, $photos);

        return Kit::start(self::id($id), self::right($content), self::at());
    }

    public static function at(string $time = '2026-12-13T10:00:00Z'): DateTimeImmutable
    {
        return new DateTimeImmutable($time);
    }

    public static function day(string $day): Day
    {
        return self::right(Day::from($day));
    }

    /**
     * @template T of object
     * @param T|InvalidInput|null $made
     * @return T
     */
    private static function right(?object $made): object
    {
        return $made === null || $made instanceof InvalidInput
            ? throw new LogicException($made->message ?? 'It was not made')
            : $made;
    }
}
