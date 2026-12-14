<?php

declare(strict_types=1);

namespace App\Application\ItemsOfMatter\Component;

use App\Application\ItemsOfMatter\Data\MatterItems;
use App\Application\ItemsOfMatter\Data\MatterItemsQuery;
use App\Application\Views\InventoryViews;

/** The items linked to the matter (not deleted), by name. The store can be down: that throws. */
final readonly class ReadMatterItems
{
    public function __construct(private InventoryViews $views)
    {
    }

    public function __invoke(MatterItemsQuery $query): MatterItems
    {
        return new MatterItems($this->views->itemsOfMatter(strtolower(trim($query->matterId))));
    }
}
