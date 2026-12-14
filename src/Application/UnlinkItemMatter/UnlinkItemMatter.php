<?php

declare(strict_types=1);

namespace App\Application\UnlinkItemMatter;

use App\Application\LinkItemMatter\Data\MatterLinking;
use App\Application\UnlinkItemMatter\Component\DropMatterLink;
use App\Domain\Item;
use App\Domain\NotFound;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the link between an item and a matter removed. */
final readonly class UnlinkItemMatter
{
    /** @return Pipeline<MatterLinking, Item, NotFound|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(MatterLinking::class, 'Unlink item matter')
            ->pipe(DropMatterLink::class);
    }
}
