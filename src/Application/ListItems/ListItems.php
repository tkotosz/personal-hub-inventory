<?php

declare(strict_types=1);

namespace App\Application\ListItems;

use App\Application\ListItems\Component\ReadItemPage;
use App\Application\ListItems\Data\ItemsQuery;
use App\Application\Views\ItemPage;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case that only reads: a page of items (by category, status, location, words), or the deleted ones. */
final readonly class ListItems
{
    /** @return Pipeline<ItemsQuery, ItemPage, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ItemsQuery::class, 'List items')
            ->pipe(ReadItemPage::class);
    }
}
