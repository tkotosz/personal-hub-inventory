<?php

declare(strict_types=1);

namespace App\Application\ShowDeadlines\Data;

use App\Application\Views\ItemDeadline;

/** The result: the deadlines, the soonest first. */
final readonly class Deadlines
{
    /** @param list<ItemDeadline> $deadlines */
    public function __construct(
        public array $deadlines,
    ) {
    }
}
