<?php

declare(strict_types=1);

namespace App\Domain;

/** A bag of a kit, which its lines name: how many liters it holds, and the item it is, when it is one. */
final readonly class KitBag
{
    public const float MAX_LITERS = 500.0;

    public function __construct(public string $name, public ?float $liters = null, public ?string $itemId = null)
    {
    }
}
