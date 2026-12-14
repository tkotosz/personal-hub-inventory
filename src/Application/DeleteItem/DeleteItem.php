<?php

declare(strict_types=1);

namespace App\Application\DeleteItem;

use App\Application\DeleteItem\Component\DeleteIt;
use App\Application\DeleteItem\Data\ItemDeletion;
use App\Domain\Item;
use App\Domain\NotAllowed;
use App\Domain\NotFound;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: an item deleted (a mistake): gone from every list and search, restorable for 30 days, then purged. */
final readonly class DeleteItem
{
    /** @return Pipeline<ItemDeletion, Item, NotAllowed|NotFound|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ItemDeletion::class, 'Delete item')
            ->pipe(DeleteIt::class);
    }
}
