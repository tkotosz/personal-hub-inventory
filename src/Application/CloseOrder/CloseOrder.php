<?php

declare(strict_types=1);

namespace App\Application\CloseOrder;

use App\Application\CloseOrder\Component\CloseIt;
use App\Application\CloseOrder\Data\Closing;
use App\Domain\InvalidInput;
use App\Domain\NotAllowed;
use App\Domain\NotFound;
use App\Domain\Order;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: an order nobody waits for anymore (canceled, never came, or nothing of it stays). */
final readonly class CloseOrder
{
    /** @return Pipeline<Closing, Order, InvalidInput|NotAllowed|NotFound|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(Closing::class, 'Close order')
            ->pipe(CloseIt::class);
    }
}
