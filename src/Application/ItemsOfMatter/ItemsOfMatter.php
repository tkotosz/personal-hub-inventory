<?php

declare(strict_types=1);

namespace App\Application\ItemsOfMatter;

use App\Application\ItemsOfMatter\Component\ReadMatterItems;
use App\Application\ItemsOfMatter\Data\MatterItems;
use App\Application\ItemsOfMatter\Data\MatterItemsQuery;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case that only reads: the items linked to a matter, for matters' page. */
final readonly class ItemsOfMatter
{
    /** @return Pipeline<MatterItemsQuery, MatterItems, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(MatterItemsQuery::class, 'Items of matter')
            ->pipe(ReadMatterItems::class);
    }
}
