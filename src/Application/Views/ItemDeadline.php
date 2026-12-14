<?php

declare(strict_types=1);

namespace App\Application\Views;

use App\Domain\Day;

/** An item in use whose warranty or return window ends soon: on which day, in how many days. */
final readonly class ItemDeadline
{
    public function __construct(
        public DeadlineKind $kind,
        public Day $date,
        public int $daysLeft,
        public ItemView $item,
    ) {
    }
}
