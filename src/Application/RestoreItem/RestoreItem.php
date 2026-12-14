<?php

declare(strict_types=1);

namespace App\Application\RestoreItem;

use App\Application\RestoreItem\Component\RestoreIt;
use App\Application\RestoreItem\Data\ItemRestoration;
use App\Domain\Item;
use App\Domain\NotAllowed;
use App\Domain\NotFound;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a deleted item back, before it is purged. */
final readonly class RestoreItem
{
    /** @return Pipeline<ItemRestoration, Item, NotAllowed|NotFound|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ItemRestoration::class, 'Restore item')
            ->pipe(RestoreIt::class);
    }
}
