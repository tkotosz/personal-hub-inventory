<?php

declare(strict_types=1);

namespace App\Application\SendOrderAlerts\Component;

use App\Application\SendOrderAlerts\Data\AlertRound;
use App\Application\SendOrderAlerts\Data\AlertsSent;
use App\Application\Shared\OwnerClock;
use App\Domain\OrderAlerts;
use App\Domain\Orders;

/**
 * The open orders, and those closed within a day (a cancellation), each told of once
 * (`inventory.notification.requested` through the notifier). The store can be down: that throws.
 */
final readonly class SendDueAlerts
{
    public function __construct(private Orders $orders, private OwnerClock $clock)
    {
    }

    public function __invoke(AlertRound $round): AlertsSent
    {
        $now = $this->clock->now();
        $count = 0;
        foreach ([...$this->orders->open(), ...$this->orders->closedSince($now->modify('-1 day'))] as $order) {
            foreach (OrderAlerts::due($order, $now, $this->clock->zone) as $alert) {
                $this->orders->notify($order, $alert);
                ++$count;
            }
        }

        return new AlertsSent($count);
    }
}
