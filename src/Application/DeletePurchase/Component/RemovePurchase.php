<?php

declare(strict_types=1);

namespace App\Application\DeletePurchase\Component;

use App\Application\DeletePurchase\Data\PurchaseDeletion;
use App\Application\Shared\OwnerClock;
use App\Domain\Inventory;
use App\Domain\NotFound;
use App\Domain\Purchase;

/**
 * The purchase removed with its file records (the files stay in the files service); its items
 * stay without it. Announced (`inventory.purchase.deleted`). The store can be down: that throws.
 */
final readonly class RemovePurchase
{
    public function __construct(private Inventory $inventory, private OwnerClock $clock)
    {
    }

    public function __invoke(PurchaseDeletion $deletion): Purchase|NotFound
    {
        $purchase = $this->inventory->purchase($deletion->id);
        if ($purchase === null) {
            return new NotFound($deletion->id, 'No such purchase');
        }
        $this->inventory->deletePurchase($purchase, $this->clock->now());

        return $purchase;
    }
}
