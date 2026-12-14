<?php

declare(strict_types=1);

namespace App\Application\CreatePurchase\Component;

use App\Application\CreatePurchase\Data\NewPurchase;
use App\Application\Shared\CategoryByName;
use App\Application\Shared\DefaultCurrency;
use App\Application\Shared\ItemFields;
use App\Application\Shared\MatterIds;
use App\Application\Shared\OwnerClock;
use App\Application\Shared\PurchaseFields;
use App\Domain\Ids;
use App\Domain\InvalidInput;
use App\Domain\Inventory;
use App\Domain\Item;
use App\Domain\Purchase;

/**
 * The purchase and its items made (each item's day by default the order's day; a refused item
 * names its place: `input.items.<n>.<field>`), their categories found or made, then kept in one
 * go with the links to the matters and announced (`inventory.purchase.created`, each
 * `inventory.item.created`). The store can be down: that throws.
 */
final readonly class KeepNewPurchase
{
    public const int MAX_ITEMS = 100;

    public function __construct(
        private Inventory $inventory,
        private Ids $ids,
        private OwnerClock $clock,
        private DefaultCurrency $currency,
        private CategoryByName $categories,
    ) {
    }

    public function __invoke(NewPurchase $new): Purchase|InvalidInput
    {
        $facts = PurchaseFields::read($new->purchase, $this->currency->currency);
        if ($facts instanceof InvalidInput) {
            return $facts;
        }
        if (count($new->items) > self::MAX_ITEMS) {
            return new InvalidInput('TOO_MANY_ITEMS', ['input', 'items'], 'At most 100 items in one purchase.');
        }
        $matterIds = MatterIds::read($new->matterIds);
        if ($matterIds instanceof InvalidInput) {
            return $matterIds;
        }
        $read = [];
        foreach ($new->items as $index => $input) {
            $item = ItemFields::read($input, $this->currency->currency, $facts->orderedOn);
            if ($item instanceof InvalidInput) {
                return new InvalidInput(
                    $item->code,
                    ['input', 'items', (string) $index, ...array_slice($item->path, 1)],
                    $item->message,
                );
            }
            $read[] = $item;
        }
        $now = $this->clock->now();
        $purchase = new Purchase($this->ids->next(), $facts, $now, $now);
        $items = [];
        foreach ($read as [$itemFacts, $category]) {
            $items[] = Item::add(
                $this->ids->next(),
                $itemFacts,
                $this->categories->idFor($category),
                $purchase->id,
                $now,
            );
        }
        $this->inventory->addPurchase($purchase, $items, $matterIds);

        return $purchase;
    }
}
