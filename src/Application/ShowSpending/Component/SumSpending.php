<?php

declare(strict_types=1);

namespace App\Application\ShowSpending\Component;

use App\Application\Shared\ItemFields;
use App\Application\ShowSpending\Data\Spending;
use App\Application\ShowSpending\Data\SpendingQuery;
use App\Application\Views\InventoryViews;
use App\Application\Views\SpendingGroupBy;
use App\Domain\InvalidInput;

/** The groups summed; a grouping or a day that is none is refused. The store can be down: that throws. */
final readonly class SumSpending
{
    public function __construct(private InventoryViews $views)
    {
    }

    public function __invoke(SpendingQuery $query): Spending|InvalidInput
    {
        $groupBy = SpendingGroupBy::tryFrom($query->groupBy);
        if ($groupBy === null) {
            return new InvalidInput('INVALID_GROUPING', ['groupBy'], 'Spending is grouped by CATEGORY or YEAR.');
        }
        $from = ItemFields::day($query->from, 'from');
        if ($from instanceof InvalidInput) {
            return new InvalidInput($from->code, ['from'], $from->message);
        }
        $to = ItemFields::day($query->to, 'to');
        if ($to instanceof InvalidInput) {
            return new InvalidInput($to->code, ['to'], $to->message);
        }

        return new Spending($this->views->spending($groupBy, $from, $to));
    }
}
