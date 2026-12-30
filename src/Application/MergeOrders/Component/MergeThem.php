<?php

declare(strict_types=1);

namespace App\Application\MergeOrders\Component;

use App\Application\MergeOrders\Data\Merging;
use App\Application\Shared\LoadOrder;
use App\Application\Shared\OwnerClock;
use App\Domain\NotAllowed;
use App\Domain\NotFound;
use App\Domain\Order;
use App\Domain\Orders;

/**
 * The stray's parcels and mails kept with the order, the stray removed (`inventory.order.merged`).
 * The store can be down: that throws.
 */
final readonly class MergeThem
{
    public function __construct(private LoadOrder $load, private Orders $orders, private OwnerClock $clock)
    {
    }

    public function __invoke(Merging $merging): Order|NotAllowed|NotFound
    {
        $stray = $this->load->existing($merging->id);
        if ($stray instanceof NotFound) {
            return $stray;
        }
        $order = $this->load->existing($merging->into);
        if ($order instanceof NotFound) {
            return $order;
        }
        if ($order->id === $stray->id || !$stray->isOpen() || !$stray->isStray()) {
            return new NotAllowed('NOT_A_STRAY', 'Only an open order known from a courier alone can be merged.');
        }
        if (!$order->isOpen()) {
            return new NotAllowed('ALREADY_CLOSED', 'The order is closed already.');
        }
        $merged = $order->with($stray, $this->clock->now());
        $this->orders->merge($merged, $stray);

        return $merged;
    }
}
