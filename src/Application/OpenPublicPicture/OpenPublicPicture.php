<?php

declare(strict_types=1);

namespace App\Application\OpenPublicPicture;

use App\Application\OpenPublicPicture\Component\ReadPicture;
use App\Application\OpenPublicPicture\Data\OpenedPicture;
use App\Application\OpenPublicPicture\Data\PublicPictureQuery;
use App\Domain\NotFound;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case that only reads: a picture of a kit on the owner's site. */
final readonly class OpenPublicPicture
{
    /** @return Pipeline<PublicPictureQuery, OpenedPicture, NotFound|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(PublicPictureQuery::class, 'Open public picture')
            ->pipe(ReadPicture::class);
    }
}
