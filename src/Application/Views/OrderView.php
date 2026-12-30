<?php

declare(strict_types=1);

namespace App\Application\Views;

use App\Domain\Day;
use App\Domain\Order;
use App\Domain\OrderAlerts;
use App\Domain\OrderMatching;

/** An order as its page and the lists show it: whether it is late, and, for a stray, where it may belong. */
final readonly class OrderView
{
    /** @param list<Order> $mayBelongTo */
    private function __construct(public Order $order, public bool $isLate, public array $mayBelongTo)
    {
    }

    /** @param list<Order> $open the open orders */
    public static function of(Order $order, array $open, Day $today): self
    {
        return new self($order, OrderAlerts::isLate($order, $today), OrderMatching::mayBelongTo($order, $open));
    }
}
