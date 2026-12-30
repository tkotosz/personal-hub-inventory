<?php

declare(strict_types=1);

namespace App\Application\MergeOrders\Data;

/** The command: the stray, and the order that takes it in. */
final readonly class Merging
{
    public function __construct(
        public string $id,
        public string $into,
    ) {
    }
}
