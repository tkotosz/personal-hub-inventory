<?php

declare(strict_types=1);

namespace App\Application\LinkItemMatter\Component;

use App\Application\LinkItemMatter\Data\MatterLinking;
use App\Application\Shared\LoadItem;
use App\Domain\InvalidInput;
use App\Domain\Inventory;
use App\Domain\Item;
use App\Domain\MatterId;
use App\Domain\NotFound;

/**
 * The link kept (the same link twice is one; the item announced as `updated`). Whether the
 * matter exists is matters' to know: inventory never asks. The store can be down: that throws.
 */
final readonly class KeepMatterLink
{
    public function __construct(private LoadItem $load, private Inventory $inventory)
    {
    }

    public function __invoke(MatterLinking $linking): Item|InvalidInput|NotFound
    {
        $matterId = MatterId::from($linking->matterId);
        if ($matterId instanceof InvalidInput) {
            return $matterId;
        }
        $item = $this->load->existing($linking->itemId);
        if ($item instanceof NotFound) {
            return $item;
        }
        $this->inventory->linkMatter($item->id, $matterId);

        return $item;
    }
}
