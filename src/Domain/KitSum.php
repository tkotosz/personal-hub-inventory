<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * What the things of a kit (or of one of its groups or bags) weigh together, carried and worn apart,
 * for one variant (null: the kit has none). How many of them have no weight yet is counted, so a sum
 * never looks complete when it is not. `things` are the lines taken.
 */
final readonly class KitSum
{
    private function __construct(
        public ?string $variant,
        public int $things,
        public int $carriedGrams,
        public int $wornGrams,
        public int $carriedNotWeighed,
        public int $wornNotWeighed,
    ) {
    }

    /**
     * A sum for each variant; one when there are none.
     *
     * @param list<KitLine> $lines
     * @param array<string, Item> $items by id
     * @param list<string> $variants
     * @return non-empty-list<self>
     */
    public static function each(array $lines, array $items, array $variants): array
    {
        return array_map(
            static fn (?string $variant): self => self::of($lines, $items, $variant),
            $variants === [] ? [null] : $variants,
        );
    }

    /** The kit of a bike weighs what the bike does as a whole: its parts are not added up. */
    public static function whole(Item $item): self
    {
        $weight = $item->facts->weight;

        return new self(null, 1, $weight->grams ?? 0, 0, $weight === null ? 1 : 0, 0);
    }

    /**
     * @param list<KitLine> $lines
     * @param array<string, Item> $items
     */
    private static function of(array $lines, array $items, ?string $variant): self
    {
        $things = 0;
        $grams = ['carried' => 0, 'worn' => 0];
        $missing = ['carried' => 0, 'worn' => 0];
        foreach ($lines as $line) {
            $item = $line->itemId === null ? null : ($items[$line->itemId] ?? null);
            if (!$line->isIn($variant) || !$line->isTakenWith($item)) {
                continue;
            }
            ++$things;
            $how = $line->isWorn ? 'worn' : 'carried';
            $weight = $line->weightWith($item);
            if ($weight === null) {
                ++$missing[$how];
            } else {
                $grams[$how] += $weight->grams * $line->quantity;
            }
        }

        return new self(
            $variant,
            $things,
            $grams['carried'],
            $grams['worn'],
            $missing['carried'],
            $missing['worn'],
        );
    }
}
