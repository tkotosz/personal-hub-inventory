<?php

declare(strict_types=1);

namespace App\Application\AddItemEntry\Data;

use App\Domain\Entry;
use App\Domain\Item;

/** The result: the entry kept, and its item (touched). */
final readonly class AddedEntry
{
    public function __construct(
        public Entry $entry,
        public Item $item,
    ) {
    }
}
