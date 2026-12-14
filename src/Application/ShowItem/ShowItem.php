<?php

declare(strict_types=1);

namespace App\Application\ShowItem;

use App\Application\ShowItem\Component\FindItem;
use App\Application\ShowItem\Data\ItemQuery;
use App\Application\Views\ItemView;
use App\Domain\NotFound;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case that only reads: an item's page. */
final readonly class ShowItem
{
    /** @return Pipeline<ItemQuery, ItemView, NotFound|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ItemQuery::class, 'Show item')
            ->pipe(FindItem::class);
    }
}
