<?php

declare(strict_types=1);

namespace App\Application\ListPublicKits;

use App\Application\ListPublicKits\Component\ReadPublicKits;
use App\Application\ListPublicKits\Data\PublicKitList;
use App\Application\ListPublicKits\Data\PublicKitsQuery;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case that only reads: the kits on the owner's site, for its visitors. */
final readonly class ListPublicKits
{
    /** @return Pipeline<PublicKitsQuery, PublicKitList, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(PublicKitsQuery::class, 'List public kits')
            ->pipe(ReadPublicKits::class);
    }
}
