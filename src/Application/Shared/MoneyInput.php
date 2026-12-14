<?php

declare(strict_types=1);

namespace App\Application\Shared;

/** An amount as given: a decimal (`24.99`), and its currency (null: the owner's). */
final readonly class MoneyInput
{
    public function __construct(public string $amount, public ?string $currency = null)
    {
    }
}
