<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * A photo of a kit all packed, kept by personal-hub's files service, with the outlines of the bags on it. Width and
 * height are those of the photo as it is shown: what the outlines are measured in.
 */
final readonly class KitPhoto
{
    /** Where this service may read files: a photo elsewhere could never be shown. */
    private const string FOLDER = 'inventory/';
    private const int MAX_SIDE = 30000;

    /** @param list<KitOutline> $outlines */
    private function __construct(
        public FileRef $file,
        public ?string $title,
        public int $width,
        public int $height,
        public array $outlines,
    ) {
    }

    /**
     * The photo, or what is wrong with it.
     *
     * @param list<KitOutline> $outlines
     * @param list<string> $path the photo's field
     */
    public static function from(
        FileRef $file,
        ?string $title,
        int $width,
        int $height,
        array $outlines,
        array $path,
    ): self|InvalidInput {
        if (!str_starts_with($file->path, self::FOLDER)) {
            return new InvalidInput('INVALID_FILE', [...$path, 'path'], "A kit's photo is in the folder inventory.");
        }
        foreach (['width' => $width, 'height' => $height] as $field => $side) {
            if ($side < 1 || $side > self::MAX_SIDE) {
                return new InvalidInput('INVALID_SIZE', [...$path, $field], 'A side of a photo is 1 to 30000 pixels.');
            }
        }
        foreach ($outlines as $index => $outline) {
            if (!$outline->isWithin($width, $height)) {
                return new InvalidInput(
                    'INVALID_OUTLINE',
                    [...$path, 'outlines', (string) $index, 'path'],
                    "The outline of \"$outline->bag\" is not on the photo: it is measured in the photo's own pixels.",
                );
            }
        }

        return new self($file, $title, $width, $height, $outlines);
    }
}
