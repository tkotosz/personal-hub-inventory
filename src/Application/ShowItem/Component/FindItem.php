<?php

declare(strict_types=1);

namespace App\Application\ShowItem\Component;

use App\Application\ShowItem\Data\ItemQuery;
use App\Application\Views\InventoryViews;
use App\Application\Views\ItemView;
use App\Domain\NotFound;

/** The item's page, or none. The store can be down: that throws. */
final readonly class FindItem
{
    public function __construct(private InventoryViews $views)
    {
    }

    public function __invoke(ItemQuery $query): ItemView|NotFound
    {
        return $this->views->item($query->id) ?? new NotFound($query->id);
    }
}
