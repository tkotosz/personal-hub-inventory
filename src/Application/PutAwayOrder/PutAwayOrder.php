<?php

declare(strict_types=1);

namespace App\Application\PutAwayOrder;

use App\Application\PutAwayOrder\Component\PutAway;
use App\Application\PutAwayOrder\Data\PuttingAway;
use App\Domain\InvalidInput;
use App\Domain\NotAllowed;
use App\Domain\NotFound;
use App\Domain\Order;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: what stays of an order becomes a purchase with its items, and the order is closed. */
final readonly class PutAwayOrder
{
    /** @return Pipeline<PuttingAway, Order, InvalidInput|NotAllowed|NotFound|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(PuttingAway::class, 'Put away order')
            ->pipe(PutAway::class);
    }
}
