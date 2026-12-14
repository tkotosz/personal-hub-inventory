<?php

declare(strict_types=1);

namespace App\Application\ListItems\Component;

use App\Application\ListItems\Data\ItemsQuery;
use App\Application\Views\InventoryViews;
use App\Application\Views\ItemPage;

/** The page read. The store can be down: that throws. */
final readonly class ReadItemPage
{
    public function __construct(private InventoryViews $views)
    {
    }

    public function __invoke(ItemsQuery $query): ItemPage
    {
        return $query->deleted
            ? $this->views->deletedItems($query->first, $query->offset)
            : $this->views->items($query->filter, $query->first, $query->offset);
    }
}
