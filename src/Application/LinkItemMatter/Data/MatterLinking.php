<?php

declare(strict_types=1);

namespace App\Application\LinkItemMatter\Data;

/** The command: an item and a matter (its id in matters). */
final readonly class MatterLinking
{
    public function __construct(
        public string $itemId,
        public string $matterId,
    ) {
    }
}
