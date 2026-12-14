<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * A file kept by personal-hub's files service (contract/files.md), as inventory records it: its
 * id, its path, its name, media type and size. The bytes never pass through this service.
 */
final readonly class FileRef
{
    private function __construct(
        public string $fileId,
        public string $path,
        public string $name,
        public ?string $mediaType,
        public ?int $size,
    ) {
    }

    /** The file as given, or why it is none: an id, a path and a name are needed. */
    public static function from(
        ?string $fileId,
        ?string $path,
        ?string $name,
        ?string $mediaType,
        ?int $size,
    ): self|InvalidInput {
        $fileId = trim($fileId ?? '');
        $path = trim($path ?? '');
        $name = trim($name ?? '');
        foreach (['fileId' => $fileId, 'path' => $path, 'name' => $name] as $field => $value) {
            if ($value === '' || mb_strlen($value) > 1000) {
                return new InvalidInput(
                    'INVALID_FILE',
                    ['input', $field],
                    "A file needs its id, path and name in the files service ($field is missing).",
                );
            }
        }
        if ($size !== null && $size < 0) {
            return new InvalidInput('INVALID_FILE', ['input', 'size'], 'A size is not negative.');
        }
        $mediaType = trim($mediaType ?? '');

        return new self($fileId, $path, $name, $mediaType === '' ? null : $mediaType, $size);
    }

    /** As kept (a store reading it back). */
    public static function restore(string $fileId, string $path, string $name, ?string $mediaType, ?int $size): self
    {
        return new self($fileId, $path, $name, $mediaType, $size);
    }
}
