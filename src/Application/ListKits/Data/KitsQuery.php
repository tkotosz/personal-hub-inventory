<?php

declare(strict_types=1);

namespace App\Application\ListKits\Data;

/** The query: every kit, or those an item is in. */
final readonly class KitsQuery
{
    public function __construct(
        public ?string $itemId = null,
    ) {
    }
}
