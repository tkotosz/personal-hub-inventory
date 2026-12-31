<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/**
 * A list of what the owner takes along (for bikepacking, for hiking), or of what one bike is made
 * of. It is written whole: `version` counts the writings, so a list read before another change does
 * not overwrite it.
 */
final readonly class Kit
{
    public function __construct(
        public string $id,
        public int $version,
        public KitContent $content,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {
    }

    public static function start(string $id, KitContent $content, DateTimeImmutable $at): self
    {
        return new self($id, 1, $content, $at, $at);
    }

    public function changed(KitContent $content, DateTimeImmutable $at): self
    {
        return new self($this->id, $this->version + 1, $content, $this->createdAt, $at);
    }
}
