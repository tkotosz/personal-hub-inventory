<?php

declare(strict_types=1);

namespace App\Application\CreateItem\Component;

use App\Application\CreateItem\Data\NewItem;
use App\Application\Shared\CategoryByName;
use App\Application\Shared\DefaultCurrency;
use App\Application\Shared\ItemFields;
use App\Application\Shared\OfficialLink;
use App\Application\Shared\OwnerClock;
use App\Domain\Ids;
use App\Domain\InvalidInput;
use App\Domain\Inventory;
use App\Domain\Item;
use App\Domain\NotFound;

/**
 * The item made of its fields (the day it arrived by default the purchase's day), in its category
 * (found by name, or made), with the link that is its official page, kept and announced
 * (`inventory.item.created`). The store can be down: that throws.
 */
final readonly class KeepNewItem
{
    public function __construct(
        private Inventory $inventory,
        private Ids $ids,
        private OwnerClock $clock,
        private DefaultCurrency $currency,
        private CategoryByName $categories,
        private OfficialLink $officialLink,
    ) {
    }

    public function __invoke(NewItem $new): Item|InvalidInput|NotFound
    {
        $purchase = null;
        if ($new->purchaseId !== null) {
            $purchase = $this->inventory->purchase($new->purchaseId);
            if ($purchase === null) {
                return new NotFound($new->purchaseId, 'No such purchase');
            }
        }
        $read = ItemFields::read($new->item, $this->currency->currency, $purchase?->facts->orderedOn);
        if ($read instanceof InvalidInput) {
            return $read;
        }
        $id = $this->ids->next();
        $official = $this->officialLink->find($id, $new->officialLink, []);
        if ($official instanceof InvalidInput) {
            return $official;
        }
        [$facts, $category] = $read;
        $item = Item::add(
            $id,
            $facts,
            $this->categories->idFor($category),
            $purchase?->id,
            $this->clock->now(),
        )->withOfficialLink($official?->id);
        $this->inventory->addItem($item, $official);

        return $item;
    }
}
