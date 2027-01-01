<?php

declare(strict_types=1);

namespace App\Application\OpenPublicPicture\Data;

/** A picture's bytes, WebP. */
final readonly class OpenedPicture
{
    public function __construct(public string $bytes)
    {
    }
}
