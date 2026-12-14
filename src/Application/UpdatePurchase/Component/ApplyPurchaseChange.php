<?php

declare(strict_types=1);

namespace App\Application\UpdatePurchase\Component;

use App\Application\Shared\DefaultCurrency;
use App\Application\Shared\OwnerClock;
use App\Application\Shared\PurchaseFields;
use App\Application\UpdatePurchase\Data\PurchaseChange;
use App\Domain\InvalidInput;
use App\Domain\Inventory;
use App\Domain\NotFound;
use App\Domain\Purchase;

/**
 * The fields given laid over the purchase's own, read again as a whole, kept and announced
 * (`inventory.purchase.updated`, its items' search documents). The store can be down: that throws.
 */
final readonly class ApplyPurchaseChange
{
    public function __construct(
        private Inventory $inventory,
        private OwnerClock $clock,
        private DefaultCurrency $currency,
    ) {
    }

    public function __invoke(PurchaseChange $change): Purchase|InvalidInput|NotFound
    {
        $purchase = $this->inventory->purchase($change->id);
        if ($purchase === null) {
            return new NotFound($change->id, 'No such purchase');
        }
        $fields = PurchaseFields::of($purchase)->overlaid($change->change, $change->given);
        $facts = PurchaseFields::read($fields, $this->currency->currency);
        if ($facts instanceof InvalidInput) {
            return $facts;
        }
        $changed = $purchase->changed($facts, $this->clock->now());
        $this->inventory->savePurchase($changed);

        return $changed;
    }
}
