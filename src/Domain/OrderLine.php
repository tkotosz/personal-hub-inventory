<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * One product of an order, as the shop's mail names it: how many, what they cost together, and a
 * guess: whether it stays in the household (to be put away as an item) or gets used up, and in
 * which category it would be. `putAway`: it became an item.
 */
final readonly class OrderLine
{
    public function __construct(
        public string $name,
        public int $quantity = 1,
        public ?Money $price = null,
        public bool $keeps = true,
        public ?string $category = null,
        public bool $putAway = false,
    ) {
    }

    public function asPutAway(): self
    {
        return new self($this->name, $this->quantity, $this->price, $this->keeps, $this->category, true);
    }
}
