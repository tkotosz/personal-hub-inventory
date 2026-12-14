<?php

declare(strict_types=1);

namespace App\Application\CreateItem;

use App\Application\CreateItem\Component\KeepNewItem;
use App\Application\CreateItem\Data\NewItem;
use App\Domain\InvalidInput;
use App\Domain\Item;
use App\Domain\NotFound;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: an item added (to a purchase, linked to matters), its category found or made, kept and announced. */
final readonly class CreateItem
{
    /** @return Pipeline<NewItem, Item, InvalidInput|NotFound|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(NewItem::class, 'Create item')
            ->pipe(KeepNewItem::class);
    }
}
