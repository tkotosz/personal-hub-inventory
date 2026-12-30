<?php

declare(strict_types=1);

namespace App\Application\AddOrder\Data;

use App\Application\Shared\PurchaseInput;

/** The command: the order's fields as given (the shop and the day are needed), and its products. */
final readonly class NewOrder
{
    /** @param list<NewLine> $lines */
    public function __construct(
        public PurchaseInput $order,
        public ?string $expectedOn = null,
        public array $lines = [],
    ) {
    }
}
