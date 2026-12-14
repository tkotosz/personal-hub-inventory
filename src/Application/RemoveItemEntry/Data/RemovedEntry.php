<?php

declare(strict_types=1);

namespace App\Application\RemoveItemEntry\Data;

use App\Domain\Item;

/** The result: the id of the entry taken out, and its item (touched). */
final readonly class RemovedEntry
{
    public function __construct(
        public string $entryId,
        public Item $item,
    ) {
    }
}
