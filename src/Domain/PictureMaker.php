<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

/** What makes the pictures of the owner's site of photos. */
interface PictureMaker
{
    /**
     * @param string $photo the bytes of the file
     * @return ?MadePicture null when the file is no picture it can read
     * @throws RuntimeException the tool is not there
     */
    public function make(string $photo): ?MadePicture;
}
