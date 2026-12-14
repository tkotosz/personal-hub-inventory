<?php

declare(strict_types=1);

namespace App\Application\AddItemEntry\Data;

/** The command: an entry for an item's timeline: a note (`text`), a link (`url`, `title`), or a file the files service keeps (`fileId`, `path`, `name`, `mediaType`, `size`) with its `role`. */
final readonly class NewEntry
{
    public function __construct(
        public string $itemId,
        public string $kind,
        public ?string $text = null,
        public ?string $url = null,
        public ?string $title = null,
        public ?string $fileId = null,
        public ?string $path = null,
        public ?string $name = null,
        public ?string $mediaType = null,
        public ?int $size = null,
        public ?string $role = null,
    ) {
    }
}
