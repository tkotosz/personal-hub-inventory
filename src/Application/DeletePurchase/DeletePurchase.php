<?php

declare(strict_types=1);

namespace App\Application\DeletePurchase;

use App\Application\DeletePurchase\Component\RemovePurchase;
use App\Application\DeletePurchase\Data\PurchaseDeletion;
use App\Domain\NotFound;
use App\Domain\Purchase;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a purchase removed for good; its items stay, without it. */
final readonly class DeletePurchase
{
    /** @return Pipeline<PurchaseDeletion, Purchase, NotFound|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(PurchaseDeletion::class, 'Delete purchase')
            ->pipe(RemovePurchase::class);
    }
}
