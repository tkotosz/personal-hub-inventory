<?php

declare(strict_types=1);

namespace App\Application\AddOrder\Data;

use App\Application\Shared\MoneyInput;

/** A product as given; `category`: the one it would be put away in. */
final readonly class NewLine
{
    public function __construct(
        public string $name,
        public ?int $quantity = null,
        public ?MoneyInput $price = null,
        public ?bool $keeps = null,
        public ?string $category = null,
    ) {
    }
}
