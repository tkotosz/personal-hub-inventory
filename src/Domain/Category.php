<?php

declare(strict_types=1);

namespace App\Domain;

/** A category the owner keeps ("Bikepacking", "Kitchen"): a flat list, one per item. */
final readonly class Category
{
    public function __construct(public string $id, public CategoryName $name)
    {
    }

    public function renamed(CategoryName $name): self
    {
        return new self($this->id, $name);
    }
}
