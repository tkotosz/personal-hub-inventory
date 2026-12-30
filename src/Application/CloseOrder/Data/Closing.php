<?php

declare(strict_types=1);

namespace App\Application\CloseOrder\Data;

/** The command: the order, and what became of it (PUT_AWAY, CANCELED or NEVER_CAME). */
final readonly class Closing
{
    public function __construct(
        public string $id,
        public string $as,
    ) {
    }
}
