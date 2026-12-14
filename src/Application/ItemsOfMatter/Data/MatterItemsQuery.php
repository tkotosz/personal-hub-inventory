<?php

declare(strict_types=1);

namespace App\Application\ItemsOfMatter\Data;

/** The query: the items linked to a matter (its id in matters). */
final readonly class MatterItemsQuery
{
    public function __construct(
        public string $matterId,
    ) {
    }
}
