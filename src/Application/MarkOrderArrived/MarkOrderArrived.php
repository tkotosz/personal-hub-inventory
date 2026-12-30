<?php

declare(strict_types=1);

namespace App\Application\MarkOrderArrived;

use App\Application\MarkOrderArrived\Component\MarkArrived;
use App\Application\MarkOrderArrived\Data\Arrival;
use App\Domain\InvalidInput;
use App\Domain\NotAllowed;
use App\Domain\NotFound;
use App\Domain\Order;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the owner has it in hand; it waits to be put away. */
final readonly class MarkOrderArrived
{
    /** @return Pipeline<Arrival, Order, InvalidInput|NotAllowed|NotFound|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(Arrival::class, 'Mark order arrived')
            ->pipe(MarkArrived::class);
    }
}
