<?php

declare(strict_types=1);

namespace App\Application\DeleteItem\Component;

use App\Application\DeleteItem\Data\ItemDeletion;
use App\Application\Shared\LoadItem;
use App\Application\Shared\OwnerClock;
use App\Domain\Inventory;
use App\Domain\Item;
use App\Domain\NotAllowed;
use App\Domain\NotFound;

/** The item deleted, kept and announced (`deleted`, its search document). The store can be down: that throws. */
final readonly class DeleteIt
{
    public function __construct(private LoadItem $load, private Inventory $inventory, private OwnerClock $clock)
    {
    }

    public function __invoke(ItemDeletion $command): Item|NotAllowed|NotFound
    {
        $item = $this->load->existing($command->id);
        if ($item instanceof NotFound) {
            return $item;
        }
        $changed = $item->delete($this->clock->now());
        if ($changed instanceof Item) {
            $this->inventory->saveItem($changed, 'deleted');
        }

        return $changed;
    }
}
