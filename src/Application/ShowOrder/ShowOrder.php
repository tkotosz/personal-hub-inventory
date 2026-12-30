<?php

declare(strict_types=1);

namespace App\Application\ShowOrder;

use App\Application\ShowOrder\Component\FindOrder;
use App\Application\ShowOrder\Data\OrderQuery;
use App\Application\Views\OrderView;
use App\Domain\NotFound;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case that only reads: an order's page. */
final readonly class ShowOrder
{
    /** @return Pipeline<OrderQuery, OrderView, NotFound|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(OrderQuery::class, 'Show order')
            ->pipe(FindOrder::class);
    }
}
