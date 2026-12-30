<?php

declare(strict_types=1);

namespace App\Application\ShowOrder\Component;

use App\Application\Shared\LoadOrder;
use App\Application\Shared\OwnerClock;
use App\Application\ShowOrder\Data\OrderQuery;
use App\Application\Views\OrderView;
use App\Domain\NotFound;
use App\Domain\Orders;

/** The order with what its page shows, or none. The store can be down: that throws. */
final readonly class FindOrder
{
    public function __construct(private LoadOrder $load, private Orders $orders, private OwnerClock $clock)
    {
    }

    public function __invoke(OrderQuery $query): OrderView|NotFound
    {
        $order = $this->load->existing($query->id);

        return $order instanceof NotFound
            ? $order
            : OrderView::of($order, $this->orders->open(), $this->clock->today());
    }
}
