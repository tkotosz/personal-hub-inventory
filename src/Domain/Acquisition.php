<?php

declare(strict_types=1);

namespace App\Domain;

/** How the owner came to have an item. */
enum Acquisition: string
{
    case Bought = 'BOUGHT';
    case Gift = 'GIFT';
    case Other = 'OTHER';
}
