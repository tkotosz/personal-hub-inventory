<?php

declare(strict_types=1);

namespace App\Application\ListClosedOrders\Component;

use App\Application\ListClosedOrders\Data\ClosedQuery;
use App\Application\Shared\OwnerClock;
use App\Application\Views\OrderPage;
use App\Application\Views\OrderView;
use App\Domain\Order;
use App\Domain\Orders;
use Safe\DateTimeImmutable;

/** The page read. The store can be down: that throws. */
final readonly class ReadClosedOrders
{
    public function __construct(private Orders $orders, private OwnerClock $clock)
    {
    }

    public function __invoke(ClosedQuery $query): OrderPage
    {
        $closed = $this->orders->closedSince(new DateTimeImmutable('2000-01-01'));
        $today = $this->clock->today();

        return new OrderPage(
            array_map(
                static fn (Order $o): OrderView => OrderView::of($o, [], $today),
                array_slice($closed, $query->offset, $query->first),
            ),
            count($closed) > $query->offset + $query->first,
            count($closed),
        );
    }
}
