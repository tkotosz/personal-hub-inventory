<?php

declare(strict_types=1);

namespace App\Application\AddPurchaseFile;

use App\Application\AddPurchaseFile\Component\KeepPurchaseFile;
use App\Application\AddPurchaseFile\Data\AddedPurchaseFile;
use App\Application\AddPurchaseFile\Data\NewPurchaseFile;
use App\Domain\InvalidInput;
use App\Domain\NotFound;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a file added to a purchase (the invoice, often days after the order). */
final readonly class AddPurchaseFile
{
    /** @return Pipeline<NewPurchaseFile, AddedPurchaseFile, InvalidInput|NotFound|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(NewPurchaseFile::class, 'Add purchase file')
            ->pipe(KeepPurchaseFile::class);
    }
}
