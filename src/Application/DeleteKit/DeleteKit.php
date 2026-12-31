<?php

declare(strict_types=1);

namespace App\Application\DeleteKit;

use App\Application\DeleteKit\Component\RemoveKit;
use App\Application\DeleteKit\Data\KitDeletion;
use App\Domain\Kit;
use App\Domain\NotFound;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a kit deleted for good; its items stay. */
final readonly class DeleteKit
{
    /** @return Pipeline<KitDeletion, Kit, NotFound|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(KitDeletion::class, 'Delete kit')
            ->pipe(RemoveKit::class);
    }
}
