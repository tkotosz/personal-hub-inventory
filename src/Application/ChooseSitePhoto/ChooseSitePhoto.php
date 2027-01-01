<?php

declare(strict_types=1);

namespace App\Application\ChooseSitePhoto;

use App\Application\ChooseSitePhoto\Component\KeepChoice;
use App\Application\ChooseSitePhoto\Data\SitePhotoChoice;
use App\Domain\InvalidInput;
use App\Domain\Item;
use App\Domain\NotFound;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the photo of an item that visitors of the owner's site see, chosen or taken away. */
final readonly class ChooseSitePhoto
{
    /** @return Pipeline<SitePhotoChoice, Item, InvalidInput|NotFound|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(SitePhotoChoice::class, 'Choose site photo')
            ->pipe(KeepChoice::class);
    }
}
