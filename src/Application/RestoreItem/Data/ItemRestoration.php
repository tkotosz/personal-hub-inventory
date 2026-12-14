<?php

declare(strict_types=1);

namespace App\Application\RestoreItem\Data;

/** The command: the deleted item to restore. */
final readonly class ItemRestoration
{
    public function __construct(public string $id)
    {
    }
}
