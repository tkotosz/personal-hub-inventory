<?php

declare(strict_types=1);

namespace App\Application\SetKitPhotos\Data;

use App\Application\Shared\KitPhotoInput;

/** The command: all photos of a kit, and the version of it that was read. */
final readonly class KitPhotosChange
{
    /** @param list<KitPhotoInput> $photos */
    public function __construct(public string $kitId, public int $version, public array $photos)
    {
    }
}
