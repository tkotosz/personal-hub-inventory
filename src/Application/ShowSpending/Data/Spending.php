<?php

declare(strict_types=1);

namespace App\Application\ShowSpending\Data;

use App\Application\Views\SpendingGroup;

/** The result: the groups. */
final readonly class Spending
{
    /** @param list<SpendingGroup> $groups */
    public function __construct(
        public array $groups,
    ) {
    }
}
