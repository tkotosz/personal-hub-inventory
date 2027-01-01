<?php

declare(strict_types=1);

namespace App\Domain;

/** A photo made ready for the owner's site: WebP, small and large, with nothing of the camera or the place in it. */
final readonly class MadePicture
{
    /** The longest side of each, in pixels. */
    public const int SMALL = 400;
    public const int LARGE = 1600;

    /** The width and height are those of the large one. */
    public function __construct(public string $small, public string $large, public int $width, public int $height)
    {
    }
}
