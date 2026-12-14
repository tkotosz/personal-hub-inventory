<?php

declare(strict_types=1);

namespace App\Application\Views;

/** Which items a list shows: those in use (the default), the gone ones, or any. */
enum ItemStatusFilter: string
{
    case InUse = 'IN_USE';
    case Gone = 'GONE';
    case Any = 'ANY';
}
