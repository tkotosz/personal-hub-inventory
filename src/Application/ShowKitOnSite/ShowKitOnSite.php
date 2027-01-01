<?php

declare(strict_types=1);

namespace App\Application\ShowKitOnSite;

use App\Application\ShowKitOnSite\Component\PutOn;
use App\Application\ShowKitOnSite\Data\KitToShow;
use App\Domain\InvalidInput;
use App\Domain\Kit;
use App\Domain\NotAllowed;
use App\Domain\NotFound;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a kit is on the owner's site from now on, or has another address there. */
final readonly class ShowKitOnSite
{
    /** @return Pipeline<KitToShow, Kit, InvalidInput|NotFound|NotAllowed|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(KitToShow::class, 'Show kit on site')
            ->pipe(PutOn::class);
    }
}
