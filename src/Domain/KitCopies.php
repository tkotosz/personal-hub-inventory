<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * The copies visitors of the owner's site get of its kits, field by field: what is not named here never leaves the
 * hub. Private things are not in them, not even as a number, nor is anything that is gone or in the trash. They are
 * made together, as a bike's kit names the kits that take the bike along, and the other way round.
 */
final readonly class KitCopies
{
    /**
     * @param array<string, Kit> $kits those on the site, by id
     * @param array<string, Item> $items by id
     * @param array<string, list<Entry>> $entries of each item, the oldest first
     */
    public function __construct(private array $kits, private array $items, private array $entries)
    {
    }

    /** Whether there is anything of a kit that visitors may see. */
    public function hasAny(Kit $kit): bool
    {
        return $kit->content->describesId === null
            ? $this->lines($kit->content->lines()) !== []
            : $this->item($kit->content->describesId) !== null;
    }

    /**
     * The items a visitor can read of in a kit: its things, its bags, the one it describes.
     *
     * @return list<string> their ids
     */
    public function itemsShown(Kit $kit): array
    {
        if (!$this->hasAny($kit)) {
            return [];
        }

        return array_values(array_unique(array_filter([
            $kit->content->describesId,
            ...array_map(static fn (KitBag $b): ?string => $b->itemId, $this->bags($kit->content)),
            ...array_map(static fn (KitLine $l): ?string => $l->itemId, $this->lines($kit->content->lines())),
        ], is_string(...))));
    }

    /**
     * @param array<string, string> $slugs the addresses of the kits, by id
     * @param string $key what the names of its pictures are made with
     * @return ?KitCopy null when there is nothing of it to show
     */
    public function of(Kit $kit, array $slugs, string $key): ?KitCopy
    {
        if (!$this->hasAny($kit)) {
            return null;
        }
        $content = $kit->content;
        $describes = $content->describesId === null ? null : $this->item($content->describesId);
        $bags = $this->bags($content);
        $variants = $this->variants($content);
        $lines = $this->lines($content->lines());
        $pictures = [];
        $picture = static function (?string $fileId) use ($key, &$pictures): ?string {
            if ($fileId === null) {
                return null;
            }
            // 32 hexadecimal characters nobody can guess, others each time the kit is put on the site
            $name = substr(hash_hmac('sha256', $fileId, $key), 0, 32);
            $pictures[$name] = $fileId;

            return $name;
        };
        $copy = [
            'name' => $content->name,
            'text' => $content->text,
            'describes' => $describes === null ? null : [
                'name' => $describes->facts->name->asString(),
                'brand' => $describes->facts->brand,
                'model' => $describes->facts->model,
                'weight' => self::weight($describes->facts->weight),
                'about' => $describes->facts->about,
                'officialLink' => $this->officialLink($describes),
                'picture' => $picture($this->photoOf($describes)),
                'packedIn' => $this->packedIn($kit, $describes, $slugs),
            ],
            'facts' => array_map(
                static fn (KitFact $f): array => ['name' => $f->name, 'value' => $f->value],
                $content->facts,
            ),
            'variants' => $variants,
            'sums' => array_map(self::sum(...), $describes === null
                ? KitSum::each($lines, $this->items, $variants)
                : [KitSum::whole($describes)]),
            'groups' => [],
            'bags' => array_map(fn (KitBag $bag): array => [
                'name' => $bag->name,
                'liters' => $bag->liters,
                'sums' => array_map(self::sum(...), KitSum::each(
                    array_values(array_filter($lines, static fn (KitLine $l): bool => $l->bag === $bag->name)),
                    $this->items,
                    $variants,
                )),
            ], $bags),
            'photos' => array_map(static fn (KitPhoto $photo): array => [
                'title' => $photo->title,
                'width' => $photo->width,
                'height' => $photo->height,
                'picture' => $picture($photo->file->fileId),
                'outlines' => array_map(
                    static fn (KitOutline $o): array => ['bag' => $o->bag, 'path' => $o->path],
                    array_values(array_filter(
                        $photo->outlines,
                        static fn (KitOutline $o): bool => self::isOneOf($bags, $o->bag),
                    )),
                ),
            ], $content->photos),
        ];
        foreach ($content->groups as $group) {
            $own = $this->lines($group->lines);
            // the name of a group with only private things would say what they are
            if ($own !== []) {
                $copy['groups'][] = [
                    'name' => $group->name,
                    'sums' => array_map(self::sum(...), KitSum::each($own, $this->items, $variants)),
                    'lines' => array_map(fn (KitLine $line): array
                        => $this->line($kit, $line, $bags, $slugs, $picture), $own),
                ];
            }
        }

        return new KitCopy($copy, ($describes === null ? '0 ' : '1 ') . Words::fold($content->name), $pictures);
    }

    /**
     * @param list<KitBag> $bags those visitors see
     * @param array<string, string> $slugs
     * @param callable(?string): ?string $picture
     * @return array<string, mixed>
     */
    private function line(Kit $kit, KitLine $line, array $bags, array $slugs, callable $picture): array
    {
        $item = $line->itemId === null ? null : $this->item($line->itemId);
        $facts = $item?->facts;

        return [
            'name' => $facts === null ? ($line->name ?? '') : $facts->name->asString(),
            'brand' => $facts === null ? $line->brand : $facts->brand,
            'model' => $facts === null ? $line->model : $facts->model,
            'part' => $line->part,
            'about' => $facts?->about,
            'quantity' => $line->quantity,
            'weight' => self::weight($line->weightWith($item)),
            'bag' => $line->bag !== null && self::isOneOf($bags, $line->bag) ? $line->bag : null,
            'variant' => $line->variant,
            'isWorn' => $line->isWorn,
            'officialLink' => $item === null ? null : $this->officialLink($item),
            'picture' => $picture($item === null ? null : $this->photoOf($item)),
            'kitSlug' => $item === null ? null : $this->kitOf($item, $kit, $slugs),
        ];
    }

    /**
     * @param list<KitLine> $lines
     * @return list<KitLine> those visitors may see
     */
    private function lines(array $lines): array
    {
        return array_values(array_filter($lines, fn (KitLine $line): bool => !$line->isPrivate
            && $line->isTakenWith($line->itemId === null ? null : ($this->items[$line->itemId] ?? null))));
    }

    /**
     * Without those that are gone or private themselves, and those with only things visitors do not see in them.
     *
     * @return list<KitBag>
     */
    private function bags(KitContent $content): array
    {
        $lines = $content->lines();

        return array_values(array_filter($content->bags, fn (KitBag $bag): bool
            => ($bag->itemId === null || $this->item($bag->itemId) !== null)
                && !$this->isPrivate($bag, $lines)
                && $this->canBeNamed($lines, static fn (KitLine $line): bool => $line->bag === $bag->name)));
    }

    /**
     * Without those that are only for things visitors do not see.
     *
     * @return list<string>
     */
    private function variants(KitContent $content): array
    {
        $lines = $content->lines();

        return array_values(array_filter($content->variants, fn (string $variant): bool
            => $this->canBeNamed($lines, static fn (KitLine $line): bool => $line->variant === $variant)));
    }

    /**
     * Whether visitors may read the name of what these lines are in: it would say what the private ones are.
     *
     * @param list<KitLine> $lines
     * @param callable(KitLine): bool $isIn
     */
    private function canBeNamed(array $lines, callable $isIn): bool
    {
        $own = array_values(array_filter($lines, $isIn));

        return $own === [] || $this->lines($own) !== [];
    }

    /** An item in use: others are not spoken of. */
    private function item(string $id): ?Item
    {
        $item = $this->items[$id] ?? null;

        return $item?->isInUse() === true ? $item : null;
    }

    private function officialLink(Item $item): ?string
    {
        $url = array_find(
            $this->entries[$item->id] ?? [],
            static fn (Entry $entry): bool => $entry->id === $item->officialLinkId,
        )?->url;

        // one kept from before such an address was refused
        return $url === null || WebAddress::hasLogin($url) ? null : $url;
    }

    /** The file of the photo the owner chose for visitors; never another one in its place. */
    private function photoOf(Item $item): ?string
    {
        return array_find(
            $this->entries[$item->id] ?? [],
            static fn (Entry $entry): bool => $entry->id === $item->sitePhotoId && $entry->isPhoto(),
        )?->file?->fileId;
    }

    /**
     * The other kits on the site that take this along.
     *
     * @param array<string, string> $slugs
     * @return list<array{slug: string, name: string}>
     */
    private function packedIn(Kit $kit, Item $item, array $slugs): array
    {
        $others = array_values(array_filter($this->kits, fn (Kit $other): bool => $other->id !== $kit->id
            && isset($slugs[$other->id])
            && $this->hasAny($other)
            && array_any(
                $this->lines($other->content->lines()),
                static fn (KitLine $line): bool => $line->itemId === $item->id,
            )));
        usort($others, static fn (Kit $a, Kit $b): int => [Words::fold($a->content->name), $a->id]
            <=> [Words::fold($b->content->name), $b->id]);

        return array_map(
            static fn (Kit $other): array => ['slug' => $slugs[$other->id] ?? '', 'name' => $other->content->name],
            $others,
        );
    }

    /**
     * The address of the kit on the site that describes this.
     *
     * @param array<string, string> $slugs
     */
    private function kitOf(Item $item, Kit $in, array $slugs): ?string
    {
        $own = array_find($this->kits, static fn (Kit $other): bool => $other->id !== $in->id
            && isset($slugs[$other->id])
            && $other->content->describesId === $item->id);

        return $own === null ? null : $slugs[$own->id] ?? null;
    }

    /**
     * Whether a private line is the bag itself: the same item, or a thing of the same name. A line of something gone
     * does not count by its name: the bag may be another one, and nobody said it is private.
     *
     * @param list<KitLine> $lines
     */
    private function isPrivate(KitBag $bag, array $lines): bool
    {
        return array_any($lines, fn (KitLine $line): bool => $line->isPrivate && (
            ($bag->itemId !== null && $line->itemId === $bag->itemId)
            || Words::fold($this->nameOf($line)) === Words::fold($bag->name)
        ));
    }

    private function nameOf(KitLine $line): string
    {
        $name = $line->itemId === null ? $line->name : ($this->items[$line->itemId] ?? null)?->facts->name->asString();

        return $name ?? '';
    }

    /** @param list<KitBag> $bags */
    private static function isOneOf(array $bags, string $name): bool
    {
        return array_any($bags, static fn (KitBag $bag): bool => $bag->name === $name);
    }

    /** @return array{grams: int, from: string}|null */
    private static function weight(?Weight $weight): ?array
    {
        return $weight === null ? null : ['grams' => $weight->grams, 'from' => $weight->from->value];
    }

    /** @return array<string, string|int|null> */
    private static function sum(KitSum $sum): array
    {
        return [
            'variant' => $sum->variant,
            'carriedGrams' => $sum->carriedGrams,
            'wornGrams' => $sum->wornGrams,
            'carriedNotWeighed' => $sum->carriedNotWeighed,
            'wornNotWeighed' => $sum->wornNotWeighed,
        ];
    }
}
