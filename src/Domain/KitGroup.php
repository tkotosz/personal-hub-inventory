<?php

declare(strict_types=1);

namespace App\Domain;

/** The things of one kind in a kit ("Sleeping", "Kitchen"), in the owner's order. */
final readonly class KitGroup
{
    /** @param list<KitLine> $lines */
    public function __construct(public string $name, public array $lines)
    {
    }

    public function with(KitLine $line): self
    {
        return new self($this->name, [...$this->lines, $line]);
    }
}
