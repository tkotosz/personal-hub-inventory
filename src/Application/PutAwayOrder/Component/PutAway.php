<?php

declare(strict_types=1);

namespace App\Application\PutAwayOrder\Component;

use App\Application\PutAwayOrder\Data\KeptItem;
use App\Application\PutAwayOrder\Data\PuttingAway;
use App\Application\Shared\CategoryByName;
use App\Application\Shared\DefaultCurrency;
use App\Application\Shared\ItemFields;
use App\Application\Shared\LoadOrder;
use App\Application\Shared\OwnerClock;
use App\Domain\CategoryName;
use App\Domain\Ids;
use App\Domain\InvalidInput;
use App\Domain\Item;
use App\Domain\ItemFacts;
use App\Domain\NotAllowed;
use App\Domain\NotFound;
use App\Domain\Order;
use App\Domain\Orders;
use App\Domain\Purchase;
use App\Domain\PurchaseFacts;

/**
 * The items read (each one's day by default the day the order arrived; a refused one names its
 * place: `input.items.<n>.<field>`), then kept in one go with their purchase, a new one or the one
 * an earlier part of the order made, and the order (`inventory.order.closed`). The store can be
 * down: that throws.
 */
final readonly class PutAway
{
    private const int MAX_ITEMS = 100;

    public function __construct(
        private LoadOrder $load,
        private Orders $orders,
        private Ids $ids,
        private OwnerClock $clock,
        private DefaultCurrency $currency,
        private CategoryByName $categories,
    ) {
    }

    public function __invoke(PuttingAway $given): Order|InvalidInput|NotAllowed|NotFound
    {
        $order = $this->load->existing($given->id);
        if ($order instanceof NotFound) {
            return $order;
        }
        $read = $this->read($given->items, $order);
        if ($read instanceof InvalidInput) {
            return $read;
        }
        $now = $this->clock->now();
        $new = null;
        if ($read !== [] && $order->purchaseId === null) {
            $facts = new PurchaseFacts(
                $order->shop,
                null,
                $order->orderNumber,
                $order->orderedOn,
                $order->total,
                null,
            );
            $new = new Purchase($this->ids->next(), $facts, $now, $now);
        }
        $purchaseId = $new->id ?? $order->purchaseId;
        $done = $order->putAway(self::linesOf($given->items), $purchaseId, $given->restToCome, $now);
        if ($done instanceof NotAllowed) {
            return $done;
        }
        $items = [];
        foreach ($read as [$facts, $category]) {
            $items[] = Item::add($this->ids->next(), $facts, $this->categories->idFor($category), $purchaseId, $now);
        }
        $this->orders->putAway($done, $new, $items);

        return $done;
    }

    /**
     * @param list<KeptItem> $items
     * @return list<array{ItemFacts, CategoryName|null}>|InvalidInput
     */
    private function read(array $items, Order $order): array|InvalidInput
    {
        if (count($items) > self::MAX_ITEMS) {
            return new InvalidInput('TOO_MANY_ITEMS', ['input', 'items'], 'At most 100 items from one order.');
        }
        $arrivedOn = $order->arrivedOn() ?? $this->clock->today();
        $read = [];
        foreach ($items as $index => $kept) {
            $item = self::isFree($kept->line, $order)
                ? ItemFields::read($kept->item, $this->currency->currency, $arrivedOn)
                : new InvalidInput('INVALID_LINE', ['input', 'line'], 'No such product, or it was put away already.');
            if ($item instanceof InvalidInput) {
                return new InvalidInput(
                    $item->code,
                    ['input', 'items', (string) $index, ...array_slice($item->path, 1)],
                    $item->message,
                );
            }
            $read[] = $item;
        }

        return $read;
    }

    private static function isFree(?int $line, Order $order): bool
    {
        return $line === null || (isset($order->lines[$line]) && !$order->lines[$line]->putAway);
    }

    /**
     * @param list<KeptItem> $items
     * @return list<int>
     */
    private static function linesOf(array $items): array
    {
        $lines = [];
        foreach ($items as $kept) {
            if ($kept->line !== null) {
                $lines[] = $kept->line;
            }
        }

        return $lines;
    }
}
