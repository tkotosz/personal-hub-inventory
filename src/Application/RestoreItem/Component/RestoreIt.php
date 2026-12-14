<?php

declare(strict_types=1);

namespace App\Application\RestoreItem\Component;

use App\Application\RestoreItem\Data\ItemRestoration;
use App\Application\Shared\LoadItem;
use App\Domain\Inventory;
use App\Domain\Item;
use App\Domain\NotAllowed;
use App\Domain\NotFound;

/** The item restored, kept and announced (`restored`, its search document). The store can be down: that throws. */
final readonly class RestoreIt
{
    public function __construct(private LoadItem $load, private Inventory $inventory)
    {
    }

    public function __invoke(ItemRestoration $command): Item|NotAllowed|NotFound
    {
        $item = $this->load->deleted($command->id);
        if ($item instanceof NotFound) {
            return $item;
        }
        $changed = $item->restore();
        if ($changed instanceof Item) {
            $this->inventory->saveItem($changed, 'restored');
        }

        return $changed;
    }
}
