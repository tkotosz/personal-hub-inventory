<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * What an order says: the shop it was ordered from, the seller when not the shop itself (a
 * marketplace partner: a warranty claim goes to them), the order number, the day it was ordered,
 * what was paid in all (shipping and fees included), and the order in the shop's account.
 */
final readonly class PurchaseFacts
{
    public function __construct(
        public string $shop,
        public ?string $seller,
        public ?string $orderNumber,
        public Day $orderedOn,
        public ?Money $total,
        public ?string $orderLink,
    ) {
    }
}
