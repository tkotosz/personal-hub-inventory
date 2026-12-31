<?php

declare(strict_types=1);

namespace App\Application\Shared;

/** A bag of a kit as given. */
final readonly class KitBagInput
{
    public function __construct(public string $name, public ?float $liters = null, public ?string $itemId = null)
    {
    }
}
