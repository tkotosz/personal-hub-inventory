<?php

declare(strict_types=1);

namespace App\Application\ReopenOrder\Data;

/** The command: the closed order. */
final readonly class Reopening
{
    public function __construct(
        public string $id,
    ) {
    }
}
