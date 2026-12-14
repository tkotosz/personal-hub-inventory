<?php

declare(strict_types=1);

namespace App\Application\Shared;

use App\Domain\Inventory;
use App\Domain\Item;
use App\Domain\NotFound;
use RuntimeException;

/** An item by id for a change: not there, or deleted, is `NotFound` (a deleted one only for restoring). */
final readonly class LoadItem
{
    public function __construct(private Inventory $inventory)
    {
    }

    /** @throws RuntimeException the store is down */
    public function existing(string $id): Item|NotFound
    {
        $item = $this->inventory->item($id);

        return $item === null || $item->deletedAt !== null ? new NotFound($id) : $item;
    }

    /** @throws RuntimeException the store is down */
    public function deleted(string $id): Item|NotFound
    {
        $item = $this->inventory->item($id);

        return $item === null || $item->deletedAt === null ? new NotFound($id, 'No such deleted item') : $item;
    }
}
