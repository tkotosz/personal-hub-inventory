<?php

declare(strict_types=1);

namespace App\Application\ListPendingOrders\Data;

use App\Application\Views\OrderView;

/** The open orders, and how many mails wait to be read (orders may still come of them). */
final readonly class PendingOrders
{
    /** @param list<OrderView> $orders */
    public function __construct(
        public array $orders,
        public int $mailsWaiting,
    ) {
    }
}
