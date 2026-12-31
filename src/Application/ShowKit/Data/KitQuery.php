<?php

declare(strict_types=1);

namespace App\Application\ShowKit\Data;

/** The query: one kit, by id. */
final readonly class KitQuery
{
    public function __construct(
        public string $id,
    ) {
    }
}
