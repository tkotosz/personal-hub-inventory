<?php

declare(strict_types=1);

namespace App\Application\ListPurchases\Component;

use App\Application\ListPurchases\Data\PurchasesQuery;
use App\Application\Views\InventoryViews;
use App\Application\Views\PurchasePage;

/** The page read. The store can be down: that throws. */
final readonly class ReadPurchasePage
{
    public function __construct(private InventoryViews $views)
    {
    }

    public function __invoke(PurchasesQuery $query): PurchasePage
    {
        return $this->views->purchases($query->shop, $query->query, $query->first, $query->offset);
    }
}
