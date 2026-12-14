<?php

declare(strict_types=1);

namespace App\Application\ShowDeadlines\Component;

use App\Application\ShowDeadlines\Data\Deadlines;
use App\Application\ShowDeadlines\Data\DeadlinesQuery;
use App\Application\Views\InventoryViews;
use App\Domain\InvalidInput;

/** The deadlines read; the days are 0 to 3660. The store can be down: that throws. */
final readonly class ReadDeadlines
{
    public function __construct(private InventoryViews $views)
    {
    }

    public function __invoke(DeadlinesQuery $query): Deadlines|InvalidInput
    {
        if ($query->withinDays < 0 || $query->withinDays > 3660) {
            return new InvalidInput('INVALID_DAYS', ['withinDays'], 'Within 0 to 3660 days.');
        }

        return new Deadlines($this->views->deadlines($query->withinDays));
    }
}
