<?php

declare(strict_types=1);

namespace App\Application\ListKits;

use App\Application\ListKits\Component\ReadKits;
use App\Application\ListKits\Data\KitList;
use App\Application\ListKits\Data\KitsQuery;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case that only reads: the kits with what they weigh, all of them or those an item is in. */
final readonly class ListKits
{
    /** @return Pipeline<KitsQuery, KitList, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(KitsQuery::class, 'List kits')
            ->pipe(ReadKits::class);
    }
}
