<?php

declare(strict_types=1);

namespace App\Application\ListPendingOrders\Component;

use App\Application\ListPendingOrders\Data\PendingOrders;
use App\Application\ListPendingOrders\Data\PendingQuery;
use App\Application\Shared\OwnerClock;
use App\Application\Views\OrderView;
use App\Domain\Order;
use App\Domain\Orders;
use App\Domain\OrderStatus;

/**
 * The open orders: those to put away first, then to pick up, out for delivery, late, and the
 * others by the day they should come (an unknown day last). The store can be down: that throws.
 */
final readonly class ReadPendingOrders
{
    public function __construct(private Orders $orders, private OwnerClock $clock)
    {
    }

    public function __invoke(PendingQuery $query): PendingOrders
    {
        $open = $this->orders->open();
        $today = $this->clock->today();
        $views = array_map(static fn (Order $o): OrderView => OrderView::of($o, $open, $today), $open);
        // a stable sort: the latest ordered first where nothing else decides
        usort($views, static fn (OrderView $a, OrderView $b): int => self::rank($a) <=> self::rank($b));

        return new PendingOrders($views, $this->orders->mailsWaiting());
    }

    /** @return array{int, string} */
    private static function rank(OrderView $view): array
    {
        $first = match ($view->order->status()) {
            OrderStatus::Arrived => 0,
            OrderStatus::ReadyToPickUp => 1,
            OrderStatus::OutForDelivery => 2,
            default => $view->isLate ? 3 : 4,
        };

        return [$first, $view->order->dueOn()->iso ?? '9999-12-31'];
    }
}
