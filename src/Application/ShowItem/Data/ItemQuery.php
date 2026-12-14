<?php

declare(strict_types=1);

namespace App\Application\ShowItem\Data;

/** The query: one item, by id (a deleted one too, so it can be restored). */
final readonly class ItemQuery
{
    public function __construct(
        public string $id,
    ) {
    }
}
