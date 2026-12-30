<?php

declare(strict_types=1);

namespace App\Application\AddOrder\Component;

use App\Application\AddOrder\Data\NewLine;
use App\Application\AddOrder\Data\NewOrder;
use App\Application\Shared\DefaultCurrency;
use App\Application\Shared\ItemFields;
use App\Application\Shared\OwnerClock;
use App\Application\Shared\PurchaseFields;
use App\Domain\Ids;
use App\Domain\InvalidInput;
use App\Domain\Line;
use App\Domain\Order;
use App\Domain\OrderLine;
use App\Domain\Orders;

/** The order read and kept (`inventory.order.created`). The store can be down: that throws. */
final readonly class KeepNewOrder
{
    private const int MAX_LINES = 100;

    public function __construct(
        private Orders $orders,
        private Ids $ids,
        private OwnerClock $clock,
        private DefaultCurrency $currency,
    ) {
    }

    public function __invoke(NewOrder $new): Order|InvalidInput
    {
        $facts = PurchaseFields::read($new->order, $this->currency->currency);
        if ($facts instanceof InvalidInput) {
            return $facts;
        }
        $expectedOn = ItemFields::day($new->expectedOn, 'expectedOn');
        if ($expectedOn instanceof InvalidInput) {
            return $expectedOn;
        }
        if (count($new->lines) > self::MAX_LINES) {
            return new InvalidInput('TOO_MANY_LINES', ['input', 'lines'], 'At most 100 products in one order.');
        }
        $lines = [];
        foreach ($new->lines as $index => $given) {
            $line = $this->line($given);
            if ($line instanceof InvalidInput) {
                return new InvalidInput(
                    $line->code,
                    ['input', 'lines', (string) $index, ...array_slice($line->path, 1)],
                    $line->message,
                );
            }
            $lines[] = $line;
        }
        $now = $this->clock->now();
        $order = new Order(
            $this->ids->next(),
            $facts->shop,
            $facts->orderNumber,
            $facts->orderedOn,
            $expectedOn,
            $facts->total,
            $lines,
            createdAt: $now,
            updatedAt: $now,
        );
        $this->orders->save($order, 'created');

        return $order;
    }

    private function line(NewLine $given): OrderLine|InvalidInput
    {
        $name = Line::optional($given->name, 'name');
        if ($name === null) {
            return new InvalidInput('INVALID_NAME', ['input', 'name'], 'A product has a name.');
        }
        if ($name instanceof InvalidInput) {
            return $name;
        }
        $price = ItemFields::money($given->price, $this->currency->currency, ['input', 'price', 'amount']);
        if ($price instanceof InvalidInput) {
            return $price;
        }
        $category = Line::optional($given->category, 'category', 100);
        if ($category instanceof InvalidInput) {
            return $category;
        }

        return new OrderLine($name, max(1, $given->quantity ?? 1), $price, $given->keeps ?? true, $category);
    }
}
