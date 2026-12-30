<?php

declare(strict_types=1);

namespace App\Application\ListClosedOrders\Data;

/** The query: a page of the closed orders. */
final readonly class ClosedQuery
{
    /**
     * @param int<1, 100> $first
     * @param int<0, max> $offset
     */
    public function __construct(
        public int $first,
        public int $offset,
    ) {
    }
}
