<?php

declare(strict_types=1);

namespace App\Application\CreatePurchase\Data;

use App\Application\Shared\ItemInput;
use App\Application\Shared\PurchaseInput;

/** The command: a purchase's fields and its items' fields. */
final readonly class NewPurchase
{
    /** @param list<ItemInput> $items */
    public function __construct(
        public PurchaseInput $purchase,
        public array $items = [],
    ) {
    }
}
