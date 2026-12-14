<?php

declare(strict_types=1);

namespace App\Application\AddPurchaseFile\Data;

use App\Domain\Purchase;
use App\Domain\PurchaseFile;

/** The result: the file kept, and its purchase (touched). */
final readonly class AddedPurchaseFile
{
    public function __construct(
        public PurchaseFile $file,
        public Purchase $purchase,
    ) {
    }
}
