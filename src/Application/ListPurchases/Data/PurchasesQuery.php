<?php

declare(strict_types=1);

namespace App\Application\ListPurchases\Data;

/** The query: a page of purchases, of a shop, holding the words of a query. */
final readonly class PurchasesQuery
{
    /**
     * @param int<1, 100> $first
     * @param int<0, max> $offset
     */
    public function __construct(
        public ?string $shop = null,
        public ?string $query = null,
        public int $first = 20,
        public int $offset = 0,
    ) {
    }
}
