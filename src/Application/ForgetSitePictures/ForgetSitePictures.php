<?php

declare(strict_types=1);

namespace App\Application\ForgetSitePictures;

use App\Application\ForgetSitePictures\Component\ForgetMade;
use App\Application\ForgetSitePictures\Data\FileChanged;
use App\Application\ForgetSitePictures\Data\PicturesForgotten;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case behind the files' events: a picture of the owner's site never outlives the photo it was made of. */
final readonly class ForgetSitePictures
{
    /** @return Pipeline<FileChanged, PicturesForgotten, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(FileChanged::class, 'Forget site pictures')
            ->pipe(ForgetMade::class);
    }
}
