<?php

declare(strict_types=1);

namespace App\Application\ForgetSitePictures\Data;

/** The command, from `files.file.updated`, `.deleted`, `.restored` and `.purged`: whose bytes are others now. */
final readonly class FileChanged
{
    public function __construct(public string $fileId)
    {
    }
}
