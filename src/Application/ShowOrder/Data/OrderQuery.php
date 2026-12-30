<?php

declare(strict_types=1);

namespace App\Application\ShowOrder\Data;

/** The query: an order by its id. */
final readonly class OrderQuery
{
    public function __construct(
        public string $id,
    ) {
    }
}
