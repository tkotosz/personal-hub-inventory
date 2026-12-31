<?php

declare(strict_types=1);

namespace App\Application\RemoveItemEntry\Component;

use App\Application\RemoveItemEntry\Data\EntryRemoval;
use App\Application\RemoveItemEntry\Data\RemovedEntry;
use App\Application\Shared\LoadItem;
use App\Application\Shared\OwnerClock;
use App\Domain\Inventory;
use App\Domain\NotFound;

/** The entry taken out, its item touched. The store can be down: that throws. */
final readonly class TakeOutEntry
{
    public function __construct(private Inventory $inventory, private LoadItem $load, private OwnerClock $clock)
    {
    }

    public function __invoke(EntryRemoval $removal): RemovedEntry|NotFound
    {
        $entry = $this->inventory->entry($removal->id);
        if ($entry === null) {
            return new NotFound($removal->id, 'No such entry');
        }
        $item = $this->load->existing($entry->itemId);
        if ($item instanceof NotFound) {
            return $item;
        }
        $now = $this->clock->now();
        $touched = $item->withoutEntry($entry->id, $now);
        $this->inventory->removeEntry($entry, $touched, $now);

        return new RemovedEntry($entry->id, $touched);
    }
}
