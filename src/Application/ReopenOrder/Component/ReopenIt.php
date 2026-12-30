<?php

declare(strict_types=1);

namespace App\Application\ReopenOrder\Component;

use App\Application\ReopenOrder\Data\Reopening;
use App\Application\Shared\LoadOrder;
use App\Application\Shared\OwnerClock;
use App\Domain\NotAllowed;
use App\Domain\NotFound;
use App\Domain\Order;
use App\Domain\Orders;

/** Kept as open again (`inventory.order.reopened`). The store can be down: that throws. */
final readonly class ReopenIt
{
    public function __construct(private LoadOrder $load, private Orders $orders, private OwnerClock $clock)
    {
    }

    public function __invoke(Reopening $reopening): Order|NotAllowed|NotFound
    {
        $order = $this->load->existing($reopening->id);
        if ($order instanceof NotFound) {
            return $order;
        }
        $open = $order->reopened($this->clock->now());
        if ($open instanceof NotAllowed) {
            return $open;
        }
        $this->orders->save($open, 'reopened');

        return $open;
    }
}
