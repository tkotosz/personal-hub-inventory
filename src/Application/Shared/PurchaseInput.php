<?php

declare(strict_types=1);

namespace App\Application\Shared;

/** A purchase's fields as given (`PurchaseFields` reads them). */
final readonly class PurchaseInput
{
    public function __construct(
        public ?string $shop = null,
        public ?string $seller = null,
        public ?string $orderNumber = null,
        public ?string $orderedOn = null,
        public ?MoneyInput $total = null,
        public ?string $orderLink = null,
    ) {
    }

    /**
     * These fields with the ones named in `$given` taken from the change (null clears), for an update.
     *
     * @param list<string> $given
     */
    public function overlaid(self $change, array $given): self
    {
        $has = static fn (string $field): bool => in_array($field, $given, true);

        return new self(
            $has('shop') ? $change->shop : $this->shop,
            $has('seller') ? $change->seller : $this->seller,
            $has('orderNumber') ? $change->orderNumber : $this->orderNumber,
            $has('orderedOn') ? $change->orderedOn : $this->orderedOn,
            $has('total') ? $change->total : $this->total,
            $has('orderLink') ? $change->orderLink : $this->orderLink,
        );
    }
}
