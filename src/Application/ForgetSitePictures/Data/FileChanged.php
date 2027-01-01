<?php

declare(strict_types=1);

namespace App\Application\ForgetSitePictures\Data;

/**
 * The command, from `files.file.updated`, `.moved`, `.deleted`, `.restored` and `.purged`: the file whose bytes are
 * others now, or which may be where this service cannot read it.
 */
final readonly class FileChanged
{
    public function __construct(public string $fileId)
    {
    }
}
