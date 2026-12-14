<?php

declare(strict_types=1);

namespace App\Application\ShowSpending;

use App\Application\ShowSpending\Component\SumSpending;
use App\Application\ShowSpending\Data\Spending;
use App\Application\ShowSpending\Data\SpendingQuery;
use App\Domain\InvalidInput;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case that only reads: what the items cost, by category or year, per currency. */
final readonly class ShowSpending
{
    /** @return Pipeline<SpendingQuery, Spending, InvalidInput|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(SpendingQuery::class, 'Show spending')
            ->pipe(SumSpending::class);
    }
}
