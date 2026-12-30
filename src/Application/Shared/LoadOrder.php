<?php

declare(strict_types=1);

namespace App\Application\Shared;

use App\Domain\NotFound;
use App\Domain\Order;
use App\Domain\Orders;
use RuntimeException;

/** An order by id, or `NotFound`. */
final readonly class LoadOrder
{
    public function __construct(private Orders $orders)
    {
    }

    /** @throws RuntimeException the store is down */
    public function existing(string $id): Order|NotFound
    {
        return $this->orders->order($id) ?? new NotFound($id, 'No such order');
    }
}
