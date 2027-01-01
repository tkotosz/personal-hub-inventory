<?php

declare(strict_types=1);

namespace App\Application\Shared;

/** A photo of a kit as given: a file in the files service, and the outlines of the bags on it. */
final readonly class KitPhotoInput
{
    /** @param list<array{string, string}> $outlines a bag's name and its path each */
    public function __construct(
        public ?string $fileId,
        public ?string $path,
        public ?string $name,
        public ?string $mediaType,
        public ?int $size,
        public ?string $title,
        public int $width,
        public int $height,
        public array $outlines = [],
    ) {
    }
}
