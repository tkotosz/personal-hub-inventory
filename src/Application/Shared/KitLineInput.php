<?php

declare(strict_types=1);

namespace App\Application\Shared;

/** A thing in a kit as given: an item by its id, or a thing in words (`name`, `brand`, `model`). */
final readonly class KitLineInput
{
    public function __construct(
        public ?string $itemId = null,
        public ?string $name = null,
        public ?string $brand = null,
        public ?string $model = null,
        public ?WeightInput $weight = null,
        public int $quantity = 1,
        public ?string $bag = null,
        public ?string $part = null,
        public ?string $variant = null,
        public bool $isWorn = false,
        public bool $isPrivate = false,
        public ?string $note = null,
    ) {
    }
}
