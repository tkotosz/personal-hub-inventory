<?php

declare(strict_types=1);

namespace App\Application\PurgeItems;

use App\Application\PurgeItems\Component\PurgeOld;
use App\Application\PurgeItems\Data\Purged;
use App\Application\PurgeItems\Data\PurgeRound;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case behind the worker's day: the items deleted more than 30 days ago removed for good. */
final readonly class PurgeItems
{
    /** @return Pipeline<PurgeRound, Purged, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(PurgeRound::class, 'Purge items')
            ->pipe(PurgeOld::class);
    }
}
