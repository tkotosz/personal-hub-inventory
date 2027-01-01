<?php

declare(strict_types=1);

namespace App\Application\RenewSiteKits;

use App\Application\RenewSiteKits\Component\RenewCopies;
use App\Application\RenewSiteKits\Data\CopiesRenewed;
use App\Application\RenewSiteKits\Data\RenewRound;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case behind the worker's day: the copies of the kits on the owner's site made anew. */
final readonly class RenewSiteKits
{
    /** @return Pipeline<RenewRound, CopiesRenewed, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(RenewRound::class, 'Renew site kits')
            ->pipe(RenewCopies::class);
    }
}
