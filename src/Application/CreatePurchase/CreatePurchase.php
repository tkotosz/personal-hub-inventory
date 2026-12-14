<?php

declare(strict_types=1);

namespace App\Application\CreatePurchase;

use App\Application\CreatePurchase\Component\KeepNewPurchase;
use App\Application\CreatePurchase\Data\NewPurchase;
use App\Domain\InvalidInput;
use App\Domain\Purchase;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a purchase with its items in one go, as an order email lists them, each item linked to the matters given. */
final readonly class CreatePurchase
{
    /** @return Pipeline<NewPurchase, Purchase, InvalidInput|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(NewPurchase::class, 'Create purchase')
            ->pipe(KeepNewPurchase::class);
    }
}
