<?php

declare(strict_types=1);

namespace App\Application\ShowSpending\Data;

/** The query: spending grouped by CATEGORY or YEAR, of the items from one day to another (each may be null). */
final readonly class SpendingQuery
{
    public function __construct(
        public string $groupBy,
        public ?string $from = null,
        public ?string $to = null,
    ) {
    }
}
