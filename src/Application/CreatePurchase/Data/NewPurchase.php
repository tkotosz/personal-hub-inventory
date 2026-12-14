<?php

declare(strict_types=1);

namespace App\Application\CreatePurchase\Data;

use App\Application\Shared\ItemInput;
use App\Application\Shared\PurchaseInput;

/** The command: a purchase's fields, its items' fields, and the matters to link every item to. */
final readonly class NewPurchase
{
    /**
     * @param list<ItemInput> $items
     * @param list<string> $matterIds
     */
    public function __construct(
        public PurchaseInput $purchase,
        public array $items = [],
        public array $matterIds = [],
    ) {
    }
}
