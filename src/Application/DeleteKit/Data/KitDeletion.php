<?php

declare(strict_types=1);

namespace App\Application\DeleteKit\Data;

/** The command: the kit to delete, for good. */
final readonly class KitDeletion
{
    public function __construct(
        public string $id,
    ) {
    }
}
