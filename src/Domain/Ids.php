<?php

declare(strict_types=1);

namespace App\Domain;

/** New ids for items, purchases, categories, entries and files: UUIDv7, ordered by time. */
interface Ids
{
    /** @return non-empty-string */
    public function next(): string;
}
