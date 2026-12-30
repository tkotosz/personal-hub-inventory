<?php

declare(strict_types=1);

namespace App\Application\ReopenOrder;

use App\Application\ReopenOrder\Component\ReopenIt;
use App\Application\ReopenOrder\Data\Reopening;
use App\Domain\NotAllowed;
use App\Domain\NotFound;
use App\Domain\Order;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: an order closed by mistake is waited for again. */
final readonly class ReopenOrder
{
    /** @return Pipeline<Reopening, Order, NotAllowed|NotFound|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(Reopening::class, 'Reopen order')
            ->pipe(ReopenIt::class);
    }
}
