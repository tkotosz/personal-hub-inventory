<?php

declare(strict_types=1);

namespace App\Application\PutAwayOrder\Data;

use App\Application\Shared\ItemInput;

/** An item's fields, and the order's product it is (its place in the list, from 0; null: none of them). */
final readonly class KeptItem
{
    public function __construct(
        public ItemInput $item,
        public ?int $line = null,
    ) {
    }
}
