<?php

declare(strict_types=1);

namespace App\Application\RemovePurchaseFile;

use App\Application\RemovePurchaseFile\Component\TakeOutPurchaseFile;
use App\Application\RemovePurchaseFile\Data\PurchaseFileRemoval;
use App\Domain\NotFound;
use App\Domain\Purchase;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a file taken off a purchase (the file stays in the files service). */
final readonly class RemovePurchaseFile
{
    /** @return Pipeline<PurchaseFileRemoval, Purchase, NotFound|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(PurchaseFileRemoval::class, 'Remove purchase file')
            ->pipe(TakeOutPurchaseFile::class);
    }
}
