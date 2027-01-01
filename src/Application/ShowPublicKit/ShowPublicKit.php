<?php

declare(strict_types=1);

namespace App\Application\ShowPublicKit;

use App\Application\ShowPublicKit\Component\FindPublicKit;
use App\Application\ShowPublicKit\Data\PublicKitQuery;
use App\Domain\NotFound;
use App\Domain\PublicKit;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case that only reads: a kit on the owner's site, for its visitors. */
final readonly class ShowPublicKit
{
    /** @return Pipeline<PublicKitQuery, PublicKit, NotFound|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(PublicKitQuery::class, 'Show public kit')
            ->pipe(FindPublicKit::class);
    }
}
