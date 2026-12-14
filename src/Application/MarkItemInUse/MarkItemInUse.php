<?php

declare(strict_types=1);

namespace App\Application\MarkItemInUse;

use App\Application\MarkItemInUse\Component\MarkInUse;
use App\Application\MarkItemInUse\Data\BackInUse;
use App\Domain\Item;
use App\Domain\NotAllowed;
use App\Domain\NotFound;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a gone item in use again (marked gone by mistake, or got back). */
final readonly class MarkItemInUse
{
    /** @return Pipeline<BackInUse, Item, NotAllowed|NotFound|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(BackInUse::class, 'Mark item in use')
            ->pipe(MarkInUse::class);
    }
}
