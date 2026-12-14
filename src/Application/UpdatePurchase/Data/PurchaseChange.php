<?php

declare(strict_types=1);

namespace App\Application\UpdatePurchase\Data;

use App\Application\Shared\PurchaseInput;

/** The command: the purchase, and the fields named in `given` taken from `change` (null clears). */
final readonly class PurchaseChange
{
    /** @param list<string> $given */
    public function __construct(
        public string $id,
        public PurchaseInput $change,
        public array $given,
    ) {
    }
}
