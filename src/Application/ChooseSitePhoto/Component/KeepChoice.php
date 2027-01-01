<?php

declare(strict_types=1);

namespace App\Application\ChooseSitePhoto\Component;

use App\Application\ChooseSitePhoto\Data\SitePhotoChoice;
use App\Application\Shared\LoadItem;
use App\Application\Shared\OwnerClock;
use App\Domain\InvalidInput;
use App\Domain\Inventory;
use App\Domain\Item;
use App\Domain\NotFound;

/** One of the item's own photos kept as the one for visitors, announced as `updated`. The store can be down: that throws. */
final readonly class KeepChoice
{
    public function __construct(private LoadItem $load, private Inventory $inventory, private OwnerClock $clock)
    {
    }

    public function __invoke(SitePhotoChoice $choice): Item|InvalidInput|NotFound
    {
        $item = $this->load->existing($choice->itemId);
        if ($item instanceof NotFound) {
            return $item;
        }
        if ($choice->entryId !== null) {
            $entry = $this->inventory->entry($choice->entryId);
            if ($entry === null || $entry->itemId !== $item->id) {
                return new NotFound($choice->entryId, 'The item has no such entry');
            }
            if (!$entry->isPhoto()) {
                return new InvalidInput('NOT_A_PHOTO', ['entryId'], 'It is none of the photos of the item.');
            }
        }
        $chosen = $item->withSitePhoto($choice->entryId, $this->clock->now());
        $this->inventory->saveItem($chosen, 'updated');

        return $chosen;
    }
}
