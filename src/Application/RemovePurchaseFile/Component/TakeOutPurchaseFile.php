<?php

declare(strict_types=1);

namespace App\Application\RemovePurchaseFile\Component;

use App\Application\RemovePurchaseFile\Data\PurchaseFileRemoval;
use App\Application\Shared\OwnerClock;
use App\Domain\Inventory;
use App\Domain\NotFound;
use App\Domain\Purchase;

/** The file's record removed, its purchase touched (`updated`). The store can be down: that throws. */
final readonly class TakeOutPurchaseFile
{
    public function __construct(private Inventory $inventory, private OwnerClock $clock)
    {
    }

    public function __invoke(PurchaseFileRemoval $removal): Purchase|NotFound
    {
        $file = $this->inventory->purchaseFile($removal->id);
        $purchase = $file === null ? null : $this->inventory->purchase($file->purchaseId);
        if ($file === null || $purchase === null) {
            return new NotFound($removal->id, 'No such file of a purchase');
        }
        $touched = $purchase->touched($this->clock->now());
        $this->inventory->removePurchaseFile($file, $touched);

        return $touched;
    }
}
