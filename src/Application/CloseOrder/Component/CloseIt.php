<?php

declare(strict_types=1);

namespace App\Application\CloseOrder\Component;

use App\Application\CloseOrder\Data\Closing;
use App\Application\Shared\LoadOrder;
use App\Application\Shared\OwnerClock;
use App\Domain\InvalidInput;
use App\Domain\NotAllowed;
use App\Domain\NotFound;
use App\Domain\Order;
use App\Domain\Orders;
use App\Domain\OrderStatus;

/** Kept as closed (`inventory.order.closed`), its mails settled. The store can be down: that throws. */
final readonly class CloseIt
{
    public function __construct(private LoadOrder $load, private Orders $orders, private OwnerClock $clock)
    {
    }

    public function __invoke(Closing $closing): Order|InvalidInput|NotAllowed|NotFound
    {
        $order = $this->load->existing($closing->id);
        if ($order instanceof NotFound) {
            return $order;
        }
        // a status that is none is refused as an open one is
        $as = OrderStatus::tryFrom($closing->as) ?? OrderStatus::Ordered;
        $closed = $order->closed($as, $this->clock->now());
        if (!$closed instanceof Order) {
            return $closed;
        }
        $this->orders->save($closed, 'closed');

        return $closed;
    }
}
