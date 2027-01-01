<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * What a kit holds: its name, some words and facts, the item it describes (a bike), the variants it
 * changes with ("Summer", "Winter"), its bags, its things in groups, and a photo or two of it all packed. Everything
 * a line or a photo names is there, no name is used twice, and no item is taken twice.
 */
final readonly class KitContent
{
    public const int MAX_TEXT = 2000;
    public const int MAX_FACTS = 30;
    public const int MAX_VARIANTS = 6;
    public const int MAX_BAGS = 30;
    public const int MAX_GROUPS = 30;
    public const int MAX_LINES = 300;
    public const int MAX_PHOTOS = 2;

    /**
     * @param list<KitFact> $facts
     * @param list<string> $variants
     * @param list<KitBag> $bags
     * @param list<KitGroup> $groups
     * @param list<KitPhoto> $photos
     */
    private function __construct(
        public string $name,
        public ?string $text,
        public ?string $describesId,
        public array $facts,
        public array $variants,
        public array $bags,
        public array $groups,
        public array $photos,
    ) {
    }

    /**
     * @param list<KitFact> $facts
     * @param list<string> $variants
     * @param list<KitBag> $bags
     * @param list<KitGroup> $groups
     * @param list<KitPhoto> $photos
     */
    public static function from(
        string $name,
        ?string $text,
        ?string $describesId,
        array $facts,
        array $variants,
        array $bags,
        array $groups,
        array $photos = [],
    ): self|InvalidInput {
        $bagNames = array_map(static fn (KitBag $b): string => $b->name, $bags);
        $groupNames = array_map(static fn (KitGroup $g): string => $g->name, $groups);
        $lines = array_merge(...array_map(static fn (KitGroup $g): array => $g->lines, $groups));

        return self::tooMany('facts', $facts, self::MAX_FACTS)
            ?? self::tooMany('variants', $variants, self::MAX_VARIANTS)
            ?? self::tooMany('bags', $bags, self::MAX_BAGS)
            ?? self::tooMany('groups', $groups, self::MAX_GROUPS)
            ?? self::tooMany('groups', $lines, self::MAX_LINES)
            ?? self::tooMany('photos', $photos, self::MAX_PHOTOS)
            ?? self::usedTwice('variants', $variants)
            ?? self::usedTwice('bags', $bagNames)
            ?? self::usedTwice('groups', $groupNames)
            ?? self::wrongLine($groups, $bagNames, $variants)
            ?? self::wrongOutline($photos, $bagNames)
            ?? new self($name, $text, $describesId, $facts, $variants, $bags, $groups, $photos);
    }

    /** @param list<KitPhoto> $photos in place of those it has */
    public function withPhotos(array $photos): self|InvalidInput
    {
        return self::from(
            $this->name,
            $this->text,
            $this->describesId,
            $this->facts,
            $this->variants,
            $this->bags,
            $this->groups,
            $photos,
        );
    }

    /** With one more thing, at the end of the group of that name (case and accents ignored), or in a new group. */
    public function with(string $group, KitLine $line): self|InvalidInput
    {
        $isIt = static fn (KitGroup $g): bool => Words::fold($g->name) === Words::fold($group);
        $groups = array_map(
            static fn (KitGroup $g): KitGroup => $isIt($g) ? $g->with($line) : $g,
            $this->groups,
        );
        if (!array_any($groups, $isIt)) {
            $groups[] = new KitGroup($group, [$line]);
        }

        return self::from(
            $this->name,
            $this->text,
            $this->describesId,
            $this->facts,
            $this->variants,
            $this->bags,
            $groups,
            $this->photos,
        );
    }

    /** @return list<KitLine> its things, group by group */
    public function lines(): array
    {
        return array_merge(...array_map(static fn (KitGroup $g): array => $g->lines, $this->groups));
    }

    /** @return list<string> the items it points to: its things', its bags', the one it describes */
    public function itemIds(): array
    {
        return array_values(array_unique(array_filter([
            $this->describesId,
            ...array_map(static fn (KitBag $b): ?string => $b->itemId, $this->bags),
            ...array_map(static fn (KitLine $l): ?string => $l->itemId, $this->lines()),
        ], is_string(...))));
    }

    /** Whether the item is one of its things or bags, or the one it describes. */
    public function holds(string $itemId): bool
    {
        return in_array($itemId, $this->itemIds(), true);
    }

    /** @param list<mixed> $list */
    private static function tooMany(string $field, array $list, int $max): ?InvalidInput
    {
        return count($list) > $max
            ? new InvalidInput('TOO_MANY', ['input', $field], "A kit has at most $max of them.")
            : null;
    }

    /** @param list<string> $names */
    private static function usedTwice(string $field, array $names): ?InvalidInput
    {
        $seen = [];
        foreach ($names as $index => $name) {
            $key = Words::fold($name);
            if (isset($seen[$key])) {
                return new InvalidInput(
                    'NAME_USED_TWICE',
                    ['input', $field, (string) $index],
                    "\"$name\" is there already.",
                );
            }
            $seen[$key] = true;
        }

        return null;
    }

    /**
     * @param list<KitGroup> $groups
     * @param list<string> $bags
     * @param list<string> $variants
     */
    private static function wrongLine(array $groups, array $bags, array $variants): ?InvalidInput
    {
        $before = [];
        foreach ($groups as $g => $group) {
            foreach ($group->lines as $l => $line) {
                $path = ['input', 'groups', (string) $g, 'lines', (string) $l];
                if ($line->bag !== null && !in_array($line->bag, $bags, true)) {
                    return new InvalidInput('NO_SUCH_BAG', [...$path, 'bag'], "The kit has no bag \"$line->bag\".");
                }
                if ($line->variant !== null && !in_array($line->variant, $variants, true)) {
                    return new InvalidInput(
                        'NO_SUCH_VARIANT',
                        [...$path, 'variant'],
                        "The kit has no variant \"$line->variant\".",
                    );
                }
                if (array_any($before, static fn (KitLine $b): bool => $line->repeats($b))) {
                    return new InvalidInput(
                        'ALREADY_IN_KIT',
                        [...$path, 'itemId'],
                        'The item is in the kit already: more of it is the quantity, a part of it needs a name.',
                    );
                }
                $before[] = $line;
            }
        }

        return null;
    }

    /**
     * @param list<KitPhoto> $photos
     * @param list<string> $bags
     */
    private static function wrongOutline(array $photos, array $bags): ?InvalidInput
    {
        foreach ($photos as $p => $photo) {
            $outlined = [];
            foreach ($photo->outlines as $o => $outline) {
                $path = ['input', 'photos', (string) $p, 'outlines', (string) $o, 'bag'];
                if (!in_array($outline->bag, $bags, true)) {
                    return new InvalidInput('NO_SUCH_BAG', $path, "The kit has no bag \"$outline->bag\".");
                }
                if (in_array($outline->bag, $outlined, true)) {
                    return new InvalidInput(
                        'NAME_USED_TWICE',
                        $path,
                        "\"$outline->bag\" has an outline on this photo already.",
                    );
                }
                $outlined[] = $outline->bag;
            }
        }

        return null;
    }
}
