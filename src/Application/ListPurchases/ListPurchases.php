<?php

declare(strict_types=1);

namespace App\Application\ListPurchases;

use App\Application\ListPurchases\Component\ReadPurchasePage;
use App\Application\ListPurchases\Data\PurchasesQuery;
use App\Application\Views\PurchasePage;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case that only reads: a page of purchases, newest ordered first. */
final readonly class ListPurchases
{
    /** @return Pipeline<PurchasesQuery, PurchasePage, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(PurchasesQuery::class, 'List purchases')
            ->pipe(ReadPurchasePage::class);
    }
}
