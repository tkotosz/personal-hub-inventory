<?php

declare(strict_types=1);

namespace App\Application\Views;

/** How spending is grouped: by category, or by year. */
enum SpendingGroupBy: string
{
    case Category = 'CATEGORY';
    case Year = 'YEAR';
}
