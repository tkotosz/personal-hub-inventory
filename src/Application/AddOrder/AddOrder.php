<?php

declare(strict_types=1);

namespace App\Application\AddOrder;

use App\Application\AddOrder\Component\KeepNewOrder;
use App\Application\AddOrder\Data\NewOrder;
use App\Domain\InvalidInput;
use App\Domain\Order;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: an order the owner adds, when no mail tells of it. */
final readonly class AddOrder
{
    /** @return Pipeline<NewOrder, Order, InvalidInput|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(NewOrder::class, 'Add order')
            ->pipe(KeepNewOrder::class);
    }
}
