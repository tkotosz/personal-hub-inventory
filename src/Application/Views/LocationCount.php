<?php

declare(strict_types=1);

namespace App\Application\Views;

/** A location in use, as most items spell it, and how many items in use are there. */
final readonly class LocationCount
{
    public function __construct(public string $name, public int $itemCount)
    {
    }
}
