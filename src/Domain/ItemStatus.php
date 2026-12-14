<?php

declare(strict_types=1);

namespace App\Domain;

/** An item in use, or gone and how: returned, sold, given away, thrown out, lost, broken. */
enum ItemStatus: string
{
    case InUse = 'IN_USE';
    case Returned = 'RETURNED';
    case Sold = 'SOLD';
    case GivenAway = 'GIVEN_AWAY';
    case ThrownOut = 'THROWN_OUT';
    case Lost = 'LOST';
    case Broken = 'BROKEN';

    public function isGone(): bool
    {
        return $this !== self::InUse;
    }

    /** Whether it may carry an amount: the refund of a return, the price of a sale. */
    public function hasAmount(): bool
    {
        return $this === self::Returned || $this === self::Sold;
    }

    /** In words, for search: `in use`, `given away`. */
    public function words(): string
    {
        return strtolower(str_replace('_', ' ', $this->value));
    }
}
