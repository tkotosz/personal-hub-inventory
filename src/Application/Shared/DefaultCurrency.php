<?php

declare(strict_types=1);

namespace App\Application\Shared;

use App\Domain\Currency;

/** The owner's currency (`INVENTORY_CURRENCY`, HUF by default): an amount given without one is in it. */
final readonly class DefaultCurrency
{
    public function __construct(public Currency $currency)
    {
    }
}
