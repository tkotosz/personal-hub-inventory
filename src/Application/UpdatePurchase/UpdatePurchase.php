<?php

declare(strict_types=1);

namespace App\Application\UpdatePurchase;

use App\Application\UpdatePurchase\Component\ApplyPurchaseChange;
use App\Application\UpdatePurchase\Data\PurchaseChange;
use App\Domain\InvalidInput;
use App\Domain\NotFound;
use App\Domain\Purchase;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a purchase's fields changed (those given; the others stay). */
final readonly class UpdatePurchase
{
    /** @return Pipeline<PurchaseChange, Purchase, InvalidInput|NotFound|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(PurchaseChange::class, 'Update purchase')
            ->pipe(ApplyPurchaseChange::class);
    }
}
