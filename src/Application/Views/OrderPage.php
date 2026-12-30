<?php

declare(strict_types=1);

namespace App\Application\Views;

/** A page of orders. */
final readonly class OrderPage
{
    /** @param list<OrderView> $orders */
    public function __construct(public array $orders, public bool $hasNextPage, public int $totalCount)
    {
    }
}
