<?php

declare(strict_types=1);

namespace App\Application\AddPurchaseFile\Component;

use App\Application\AddPurchaseFile\Data\AddedPurchaseFile;
use App\Application\AddPurchaseFile\Data\NewPurchaseFile;
use App\Application\Shared\OwnerClock;
use App\Domain\FileRef;
use App\Domain\FileRole;
use App\Domain\Ids;
use App\Domain\InvalidInput;
use App\Domain\Inventory;
use App\Domain\NotFound;
use App\Domain\PurchaseFile;

/** The file kept with the purchase, the purchase touched (`updated`). The store can be down: that throws. */
final readonly class KeepPurchaseFile
{
    public function __construct(private Inventory $inventory, private Ids $ids, private OwnerClock $clock)
    {
    }

    public function __invoke(NewPurchaseFile $new): AddedPurchaseFile|InvalidInput|NotFound
    {
        $purchase = $this->inventory->purchase($new->purchaseId);
        if ($purchase === null) {
            return new NotFound($new->purchaseId, 'No such purchase');
        }
        $role = FileRole::tryFrom($new->role ?? 'RECEIPT');
        if ($role === null) {
            return new InvalidInput(
                'INVALID_FILE',
                ['input', 'role'],
                'A role is RECEIPT, WARRANTY, MANUAL, PHOTO or OTHER.',
            );
        }
        $file = FileRef::from($new->fileId, $new->path, $new->name, $new->mediaType, $new->size);
        if ($file instanceof InvalidInput) {
            return $file;
        }
        $now = $this->clock->now();
        $kept = new PurchaseFile($this->ids->next(), $purchase->id, $file, $role, $now);
        $touched = $purchase->touched($now);
        $this->inventory->addPurchaseFile($kept, $touched);

        return new AddedPurchaseFile($kept, $touched);
    }
}
