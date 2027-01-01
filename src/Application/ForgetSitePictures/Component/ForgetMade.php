<?php

declare(strict_types=1);

namespace App\Application\ForgetSitePictures\Component;

use App\Application\ForgetSitePictures\Data\FileChanged;
use App\Application\ForgetSitePictures\Data\PicturesForgotten;
use App\Domain\SitePictures;

/** What was made of the file is gone; the worker's next round makes it again, if it can. The store can be down: that throws. */
final readonly class ForgetMade
{
    public function __construct(private SitePictures $pictures)
    {
    }

    public function __invoke(FileChanged $file): PicturesForgotten
    {
        $this->pictures->forget($file->fileId);

        return new PicturesForgotten();
    }
}
