<?php

declare(strict_types=1);

namespace App\Application\PurgeItems\Data;

/** The result: how many items were removed for good. */
final readonly class Purged
{
    public function __construct(
        public int $count,
    ) {
    }
}
