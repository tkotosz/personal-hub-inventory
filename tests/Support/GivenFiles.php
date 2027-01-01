<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Domain\Files;
use App\Domain\MadePicture;
use App\Domain\PictureMaker;
use RuntimeException;

/** The hub's files as the test gives them, and pictures that only say what they were made of. */
final class GivenFiles implements Files, PictureMaker
{
    /** @var array<string, string> the bytes by the file's id; `no picture` is none */
    public array $files = [];

    public bool $isDown = false;

    public function read(string $fileId): ?string
    {
        return $this->isDown ? throw new RuntimeException('The files service is down') : $this->files[$fileId] ?? null;
    }

    public function make(string $photo): ?MadePicture
    {
        return $photo === 'no picture' ? null : new MadePicture("small $photo", "large $photo", 1600, 1120);
    }
}
