<?php

declare(strict_types=1);

namespace App\Application\Views;

/** A page of purchases: the purchases, whether more follow, how many there are in all. */
final readonly class PurchasePage
{
    /** @param list<PurchaseView> $purchases */
    public function __construct(public array $purchases, public bool $hasNextPage, public int $totalCount)
    {
    }
}
