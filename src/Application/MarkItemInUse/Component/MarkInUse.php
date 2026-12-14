<?php

declare(strict_types=1);

namespace App\Application\MarkItemInUse\Component;

use App\Application\MarkItemInUse\Data\BackInUse;
use App\Application\Shared\LoadItem;
use App\Application\Shared\OwnerClock;
use App\Domain\Inventory;
use App\Domain\Item;
use App\Domain\NotAllowed;
use App\Domain\NotFound;

/** The item in use again, kept and announced (`updated`). The store can be down: that throws. */
final readonly class MarkInUse
{
    public function __construct(private LoadItem $load, private Inventory $inventory, private OwnerClock $clock)
    {
    }

    public function __invoke(BackInUse $command): Item|NotAllowed|NotFound
    {
        $item = $this->load->existing($command->id);
        if ($item instanceof NotFound) {
            return $item;
        }
        $changed = $item->inUseAgain($this->clock->now());
        if ($changed instanceof Item) {
            $this->inventory->saveItem($changed, 'updated');
        }

        return $changed;
    }
}
