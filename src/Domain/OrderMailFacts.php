<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * What a mail says about an order: what happened, the shop, and whatever else it names. A text it
 * does not give is empty, a day or an amount null. The reader makes these; nothing in them is
 * trusted further than showing it to the owner. `openOrderShop`: the open order's shop it is about, as
 * that order names it (a courier names a shop's company, the shop its brand); empty when none.
 */
final readonly class OrderMailFacts
{
    /** @param list<OrderLine> $lines */
    public function __construct(
        public OrderMailKind $kind,
        public string $shop,
        public string $orderNumber = '',
        public string $courier = '',
        public string $parcelNumber = '',
        public ?Day $expectedOn = null,
        public string $pickupPlace = '',
        public string $pickupCode = '',
        public ?Day $pickupLastDay = null,
        public ?Money $total = null,
        public array $lines = [],
        public string $openOrderShop = '',
    ) {
    }

    /** Whether it is about this shop, by either name. */
    public function isOf(string $shop): bool
    {
        return ShopName::same($shop, $this->shop) || ShopName::same($shop, $this->openOrderShop);
    }

    /** A courier's mail names the parcel and its sender, not the order. */
    public function isFromCourier(): bool
    {
        return $this->orderNumber === '' && $this->parcelNumber !== '';
    }
}
