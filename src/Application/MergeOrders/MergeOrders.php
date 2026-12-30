<?php

declare(strict_types=1);

namespace App\Application\MergeOrders;

use App\Application\MergeOrders\Component\MergeThem;
use App\Application\MergeOrders\Data\Merging;
use App\Domain\NotAllowed;
use App\Domain\NotFound;
use App\Domain\Order;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the owner says which order a stray parcel belongs to. */
final readonly class MergeOrders
{
    /** @return Pipeline<Merging, Order, NotAllowed|NotFound|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(Merging::class, 'Merge orders')
            ->pipe(MergeThem::class);
    }
}
