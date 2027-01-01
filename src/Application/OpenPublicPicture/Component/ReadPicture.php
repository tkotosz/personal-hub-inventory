<?php

declare(strict_types=1);

namespace App\Application\OpenPublicPicture\Component;

use App\Application\OpenPublicPicture\Data\OpenedPicture;
use App\Application\OpenPublicPicture\Data\PublicPictureQuery;
use App\Domain\NotFound;
use App\Domain\PublicKits;

/** The picture, or none. The store can be down: that throws. */
final readonly class ReadPicture
{
    public function __construct(private PublicKits $kits)
    {
    }

    public function __invoke(PublicPictureQuery $query): OpenedPicture|NotFound
    {
        $bytes = $this->kits->picture($query->name, $query->size);

        return $bytes === null ? new NotFound($query->name, 'No such picture') : new OpenedPicture($bytes);
    }
}
