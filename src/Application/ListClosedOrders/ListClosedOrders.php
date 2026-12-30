<?php

declare(strict_types=1);

namespace App\Application\ListClosedOrders;

use App\Application\ListClosedOrders\Component\ReadClosedOrders;
use App\Application\ListClosedOrders\Data\ClosedQuery;
use App\Application\Views\OrderPage;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case that only reads: a page of the closed orders, the latest closed first. */
final readonly class ListClosedOrders
{
    /** @return Pipeline<ClosedQuery, OrderPage, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ClosedQuery::class, 'List closed orders')
            ->pipe(ReadClosedOrders::class);
    }
}
