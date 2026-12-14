<?php

declare(strict_types=1);

namespace App\Application\ShowDeadlines\Data;

/** The query: the deadlines from today to within the days given. */
final readonly class DeadlinesQuery
{
    public function __construct(
        public int $withinDays = 60,
    ) {
    }
}
