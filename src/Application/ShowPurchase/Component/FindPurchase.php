<?php

declare(strict_types=1);

namespace App\Application\ShowPurchase\Component;

use App\Application\ShowPurchase\Data\PurchaseQuery;
use App\Application\Views\InventoryViews;
use App\Application\Views\PurchaseView;
use App\Domain\NotFound;

/** The purchase's page, or none. The store can be down: that throws. */
final readonly class FindPurchase
{
    public function __construct(private InventoryViews $views)
    {
    }

    public function __invoke(PurchaseQuery $query): PurchaseView|NotFound
    {
        return $this->views->purchase($query->id) ?? new NotFound($query->id, 'No such purchase');
    }
}
