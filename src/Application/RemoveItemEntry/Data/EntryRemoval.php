<?php

declare(strict_types=1);

namespace App\Application\RemoveItemEntry\Data;

/** The command: the entry to take out. */
final readonly class EntryRemoval
{
    public function __construct(
        public string $id,
    ) {
    }
}
