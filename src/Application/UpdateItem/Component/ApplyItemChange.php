<?php

declare(strict_types=1);

namespace App\Application\UpdateItem\Component;

use App\Application\Shared\CategoryByName;
use App\Application\Shared\DefaultCurrency;
use App\Application\Shared\ItemFields;
use App\Application\Shared\LoadItem;
use App\Application\Shared\OfficialLink;
use App\Application\Shared\OwnerClock;
use App\Application\UpdateItem\Data\ItemChange;
use App\Domain\InvalidInput;
use App\Domain\Inventory;
use App\Domain\Item;
use App\Domain\NotFound;

/**
 * The fields given laid over the item's own, read again as a whole (so every rule holds for the
 * result), its category found or made, its official page one of its links or a new one, kept and
 * announced (`updated`). The store can be down: that throws.
 */
final readonly class ApplyItemChange
{
    public function __construct(
        private LoadItem $load,
        private Inventory $inventory,
        private OwnerClock $clock,
        private DefaultCurrency $currency,
        private CategoryByName $categories,
        private OfficialLink $officialLink,
    ) {
    }

    public function __invoke(ItemChange $change): Item|InvalidInput|NotFound
    {
        $item = $this->load->existing($change->id);
        if ($item instanceof NotFound) {
            return $item;
        }
        $category = $item->categoryId === null ? null : $this->inventory->category($item->categoryId);
        $fields = ItemFields::of($item, $category?->name->asString())->overlaid($change->change, $change->given);
        $read = ItemFields::read($fields, $this->currency->currency, null);
        if ($read instanceof InvalidInput) {
            return $read;
        }
        $purchaseId = $item->purchaseId;
        if (in_array('purchaseId', $change->given, true)) {
            $purchaseId = $change->purchaseId === null || trim($change->purchaseId) === '' ? null : $change->purchaseId;
            if ($purchaseId !== null && $this->inventory->purchase($purchaseId) === null) {
                return new NotFound($purchaseId, 'No such purchase');
            }
        }
        $entries = [];
        $official = null;
        $officialId = $item->officialLinkId;
        if (in_array('officialLink', $change->given, true)) {
            $entries = $this->inventory->entriesOf([$item->id])[$item->id] ?? [];
            $official = $this->officialLink->find($item->id, $change->officialLink, $entries);
            if ($official instanceof InvalidInput) {
                return $official;
            }
            $officialId = $official?->id;
        }
        [$facts, $categoryName] = $read;
        $changed = $item
            ->changed($facts, $this->categories->idFor($categoryName), $purchaseId, $this->clock->now())
            ->withOfficialLink($officialId);
        if ($official !== null && !in_array($official, $entries, true)) {
            $this->inventory->addEntry($official, $changed);
        } else {
            $this->inventory->saveItem($changed, 'updated');
        }

        return $changed;
    }
}
