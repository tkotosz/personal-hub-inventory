<?php

declare(strict_types=1);

namespace App\Application\MarkItemGone;

use App\Application\MarkItemGone\Component\MarkGone;
use App\Application\MarkItemGone\Data\Going;
use App\Domain\InvalidInput;
use App\Domain\Item;
use App\Domain\NotAllowed;
use App\Domain\NotFound;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: an item marked gone (returned, sold, …) since a day, with the refund or the sale's price. */
final readonly class MarkItemGone
{
    /** @return Pipeline<Going, Item, InvalidInput|NotAllowed|NotFound|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(Going::class, 'Mark item gone')
            ->pipe(MarkGone::class);
    }
}
