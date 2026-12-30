<?php

declare(strict_types=1);

namespace App\Application\ListPendingOrders;

use App\Application\ListPendingOrders\Component\ReadPendingOrders;
use App\Application\ListPendingOrders\Data\PendingOrders;
use App\Application\ListPendingOrders\Data\PendingQuery;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case that only reads: the orders not closed, those to act on first. */
final readonly class ListPendingOrders
{
    /** @return Pipeline<PendingQuery, PendingOrders, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(PendingQuery::class, 'List pending orders')
            ->pipe(ReadPendingOrders::class);
    }
}
