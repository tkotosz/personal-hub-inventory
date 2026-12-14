<?php

declare(strict_types=1);

namespace App\Application\DeleteItem\Data;

/** The command: the item to delete. */
final readonly class ItemDeletion
{
    public function __construct(public string $id)
    {
    }
}
