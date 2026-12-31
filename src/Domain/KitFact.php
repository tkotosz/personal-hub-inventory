<?php

declare(strict_types=1);

namespace App\Domain;

/** A fact about a kit, as the owner writes it: "Frame", "Steel". */
final readonly class KitFact
{
    public function __construct(public string $name, public string $value)
    {
    }
}
