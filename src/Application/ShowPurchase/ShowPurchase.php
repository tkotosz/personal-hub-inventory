<?php

declare(strict_types=1);

namespace App\Application\ShowPurchase;

use App\Application\ShowPurchase\Component\FindPurchase;
use App\Application\ShowPurchase\Data\PurchaseQuery;
use App\Application\Views\PurchaseView;
use App\Domain\NotFound;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case that only reads: a purchase's page (its files, its items). */
final readonly class ShowPurchase
{
    /** @return Pipeline<PurchaseQuery, PurchaseView, NotFound|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(PurchaseQuery::class, 'Show purchase')
            ->pipe(FindPurchase::class);
    }
}
