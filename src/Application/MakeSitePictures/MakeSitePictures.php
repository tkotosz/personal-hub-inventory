<?php

declare(strict_types=1);

namespace App\Application\MakeSitePictures;

use App\Application\MakeSitePictures\Component\MakeWaiting;
use App\Application\MakeSitePictures\Data\PictureRound;
use App\Application\MakeSitePictures\Data\PicturesMade;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case of the worker: the pictures of the kits on the owner's site that are still missing. */
final readonly class MakeSitePictures
{
    /** @return Pipeline<PictureRound, PicturesMade, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(PictureRound::class, 'Make site pictures')
            ->pipe(MakeWaiting::class);
    }
}
