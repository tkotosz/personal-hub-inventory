<?php

declare(strict_types=1);

namespace App\Application\Views;

/** A page of items: the items, whether more follow, how many there are in all. */
final readonly class ItemPage
{
    /** @param list<ItemView> $items */
    public function __construct(public array $items, public bool $hasNextPage, public int $totalCount)
    {
    }
}
