<?php

declare(strict_types=1);

namespace App\Application\LinkItemMatter;

use App\Application\LinkItemMatter\Component\KeepMatterLink;
use App\Application\LinkItemMatter\Data\MatterLinking;
use App\Domain\InvalidInput;
use App\Domain\Item;
use App\Domain\NotFound;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: an item linked to a matter in matters (a matter that ended in the purchase, or one about the item). */
final readonly class LinkItemMatter
{
    /** @return Pipeline<MatterLinking, Item, InvalidInput|NotFound|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(MatterLinking::class, 'Link item matter')
            ->pipe(KeepMatterLink::class);
    }
}
