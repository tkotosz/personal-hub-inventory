<?php

declare(strict_types=1);

namespace App\Application\DeletePurchase\Data;

/** The command: the purchase to delete. */
final readonly class PurchaseDeletion
{
    public function __construct(
        public string $id,
    ) {
    }
}
