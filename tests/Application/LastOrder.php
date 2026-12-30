<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ListPendingOrders\Data\PendingOrders;
use App\Application\ListPendingOrders\Data\PendingQuery;
use App\Application\ListPendingOrders\ListPendingOrders;
use App\Application\Views\OrderView;
use App\Domain\Order;
use App\Domain\OrderNumber;
use Closure;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The orders as the lists show them, and the one "the order" means: the last one added. */
final class LastOrder
{
    public ?string $id = null;

    public function __construct(private readonly Pipelines $pipelines)
    {
    }

    /** @return list<OrderView> */
    public function open(): array
    {
        $pending = $this->pipelines->run(ListPendingOrders::class, new PendingQuery());
        Assert::isInstanceOf($pending, PendingOrders::class);

        return $pending->orders;
    }

    public function from(string $shop): OrderView
    {
        return $this->only(static fn (Order $o): bool => $o->shop === $shop);
    }

    public function numbered(string $number): OrderView
    {
        return $this->only(static fn (Order $o): bool => OrderNumber::same($o->orderNumber ?? '', $number));
    }

    public function stray(): OrderView
    {
        return $this->only(static fn (Order $o): bool => $o->isStray());
    }

    public function current(): string
    {
        // a scenario whose order came by mail has only that one
        return $this->id ??= $this->only(static fn (Order $o): bool => true)->order->id;
    }

    /** @param Closure(Order): bool $which */
    private function only(Closure $which): OrderView
    {
        $found = array_values(array_filter($this->open(), static fn (OrderView $v): bool => $which($v->order)));
        Assert::count($found, 1);

        return $found[0];
    }
}
