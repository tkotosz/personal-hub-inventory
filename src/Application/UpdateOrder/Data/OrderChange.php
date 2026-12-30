<?php

declare(strict_types=1);

namespace App\Application\UpdateOrder\Data;

use App\Application\Shared\PurchaseInput;

/** The command: the order, and the fields named in `given` taken from the change (null clears). */
final readonly class OrderChange
{
    /** @param list<string> $given */
    public function __construct(
        public string $id,
        public PurchaseInput $change,
        public ?string $expectedOn,
        public array $given,
    ) {
    }
}
