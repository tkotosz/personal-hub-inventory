<?php

declare(strict_types=1);

namespace App\Application\UpdateOrder;

use App\Application\UpdateOrder\Component\ApplyOrderChange;
use App\Application\UpdateOrder\Data\OrderChange;
use App\Domain\InvalidInput;
use App\Domain\NotFound;
use App\Domain\Order;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: an order's fields corrected (those given; the others stay). */
final readonly class UpdateOrder
{
    /** @return Pipeline<OrderChange, Order, InvalidInput|NotFound|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(OrderChange::class, 'Update order')
            ->pipe(ApplyOrderChange::class);
    }
}
