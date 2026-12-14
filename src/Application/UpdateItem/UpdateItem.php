<?php

declare(strict_types=1);

namespace App\Application\UpdateItem;

use App\Application\UpdateItem\Component\ApplyItemChange;
use App\Application\UpdateItem\Data\ItemChange;
use App\Domain\InvalidInput;
use App\Domain\Item;
use App\Domain\NotFound;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: an item's fields changed (those given; the others stay), kept and announced. */
final readonly class UpdateItem
{
    /** @return Pipeline<ItemChange, Item, InvalidInput|NotFound|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ItemChange::class, 'Update item')
            ->pipe(ApplyItemChange::class);
    }
}
