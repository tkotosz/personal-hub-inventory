<?php

declare(strict_types=1);

namespace App\Application\ShowPurchase\Data;

/** The query: one purchase, by id. */
final readonly class PurchaseQuery
{
    public function __construct(
        public string $id,
    ) {
    }
}
