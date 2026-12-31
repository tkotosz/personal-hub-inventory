<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * One thing in a kit: an item of the inventory, or a thing in words (`name`, `brand`, `model`) that
 * is not kept there. An item's weight is its own; `weight` is only that of a thing in words, or of a
 * `part` of an item packed apart (the tent's poles). `bag` and `variant` name the kit's own; without
 * a variant it is always taken. Worn things (and what is fixed to the bike) are not carried.
 */
final readonly class KitLine
{
    public const int MAX_QUANTITY = 1000;
    public const int MAX_NOTE = 500;

    public function __construct(
        public ?string $itemId,
        public ?string $name = null,
        public ?string $brand = null,
        public ?string $model = null,
        public ?Weight $weight = null,
        public int $quantity = 1,
        public ?string $bag = null,
        public ?string $part = null,
        public ?string $variant = null,
        public bool $isWorn = false,
        public bool $isPrivate = false,
        public ?string $note = null,
    ) {
    }

    /** What one of it weighs here, from its item; null: not known. */
    public function weightWith(?Item $item): ?Weight
    {
        return $this->itemId === null || $this->part !== null ? $this->weight : $item?->facts->weight;
    }

    /** Whether it is taken: an item that is gone or in the trash is not, though it stays on the list. */
    public function isTakenWith(?Item $item): bool
    {
        return $this->itemId === null || ($item !== null && $item->isInUse());
    }

    public function isIn(?string $variant): bool
    {
        return $this->variant === null || $variant === null || $this->variant === $variant;
    }

    /**
     * Whether both would be the same thing taken twice: the same item for a variant they share, not
     * two different parts of it.
     */
    public function repeats(self $other): bool
    {
        return $this->itemId !== null
            && $this->itemId === $other->itemId
            && $this->isIn($other->variant)
            && ($this->part === null || $other->part === null || $this->part === $other->part);
    }
}
