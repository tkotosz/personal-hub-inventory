<?php

declare(strict_types=1);

namespace App\Application\SetKitPhotos;

use App\Application\SetKitPhotos\Component\PutPhotos;
use App\Application\SetKitPhotos\Data\KitPhotosChange;
use App\Domain\InvalidInput;
use App\Domain\Kit;
use App\Domain\NotAllowed;
use App\Domain\NotFound;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the photos of a kit with the outlines of its bags, in place of those it had; the rest stays. */
final readonly class SetKitPhotos
{
    /** @return Pipeline<KitPhotosChange, Kit, InvalidInput|NotFound|NotAllowed|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(KitPhotosChange::class, 'Set kit photos')
            ->pipe(PutPhotos::class);
    }
}
