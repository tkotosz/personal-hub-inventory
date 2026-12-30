<?php

declare(strict_types=1);

namespace App\Application\UpdateOrder\Component;

use App\Application\Shared\DefaultCurrency;
use App\Application\Shared\ItemFields;
use App\Application\Shared\LoadOrder;
use App\Application\Shared\MoneyInput;
use App\Application\Shared\OwnerClock;
use App\Application\Shared\PurchaseFields;
use App\Application\Shared\PurchaseInput;
use App\Application\UpdateOrder\Data\OrderChange;
use App\Domain\InvalidInput;
use App\Domain\NotFound;
use App\Domain\Order;
use App\Domain\Orders;

/**
 * The fields given laid over the order's own, read again as a whole and kept
 * (`inventory.order.updated`). The store can be down: that throws.
 */
final readonly class ApplyOrderChange
{
    public function __construct(
        private LoadOrder $load,
        private Orders $orders,
        private OwnerClock $clock,
        private DefaultCurrency $currency,
    ) {
    }

    public function __invoke(OrderChange $change): Order|InvalidInput|NotFound
    {
        $order = $this->load->existing($change->id);
        if ($order instanceof NotFound) {
            return $order;
        }
        $total = $order->total;
        $fields = new PurchaseInput(
            $order->shop,
            null,
            $order->orderNumber,
            $order->orderedOn->iso,
            $total === null ? null : new MoneyInput($total->decimal(), $total->currency->code),
        );
        $facts = PurchaseFields::read($fields->overlaid($change->change, $change->given), $this->currency->currency);
        if ($facts instanceof InvalidInput) {
            return $facts;
        }
        $expectedOn = in_array('expectedOn', $change->given, true)
            ? ItemFields::day($change->expectedOn, 'expectedOn')
            : $order->expectedOn;
        if ($expectedOn instanceof InvalidInput) {
            return $expectedOn;
        }
        $changed = $order->corrected($facts, $expectedOn, $this->clock->now());
        $this->orders->save($changed, 'updated');

        return $changed;
    }
}
