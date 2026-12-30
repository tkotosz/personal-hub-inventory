<?php

declare(strict_types=1);

namespace App\Application\MarkOrderArrived\Component;

use App\Application\MarkOrderArrived\Data\Arrival;
use App\Application\Shared\ItemFields;
use App\Application\Shared\LoadOrder;
use App\Application\Shared\OwnerClock;
use App\Domain\InvalidInput;
use App\Domain\NotAllowed;
use App\Domain\NotFound;
use App\Domain\Order;
use App\Domain\Orders;

/** Kept as arrived (`inventory.order.arrived`). The store can be down: that throws. */
final readonly class MarkArrived
{
    public function __construct(private LoadOrder $load, private Orders $orders, private OwnerClock $clock)
    {
    }

    public function __invoke(Arrival $arrival): Order|InvalidInput|NotAllowed|NotFound
    {
        $order = $this->load->existing($arrival->id);
        if ($order instanceof NotFound) {
            return $order;
        }
        $on = ItemFields::day($arrival->on, 'on') ?? $this->clock->today();
        if ($on instanceof InvalidInput) {
            return $on;
        }
        $arrived = $order->arrived($on, $this->clock->now());
        if ($arrived instanceof NotAllowed) {
            return $arrived;
        }
        $this->orders->save($arrived, 'arrived');

        return $arrived;
    }
}
