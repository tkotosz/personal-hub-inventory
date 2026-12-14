<?php

declare(strict_types=1);

namespace App\Application\UnlinkItemMatter\Component;

use App\Application\LinkItemMatter\Data\MatterLinking;
use App\Application\Shared\LoadItem;
use App\Domain\Inventory;
use App\Domain\Item;
use App\Domain\NotFound;

/** The link removed (the item announced as `updated`); none there is `NotFound`. The store can be down: that throws. */
final readonly class DropMatterLink
{
    public function __construct(private LoadItem $load, private Inventory $inventory)
    {
    }

    public function __invoke(MatterLinking $linking): Item|NotFound
    {
        $item = $this->load->existing($linking->itemId);
        if ($item instanceof NotFound) {
            return $item;
        }

        return $this->inventory->unlinkMatter($item->id, strtolower(trim($linking->matterId)))
            ? $item
            : new NotFound($linking->matterId, 'The item is not linked to that matter');
    }
}
