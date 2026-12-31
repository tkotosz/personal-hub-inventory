<?php

declare(strict_types=1);

namespace App\Application\CreateItem\Data;

use App\Application\Shared\ItemInput;

/** The command: a new item's fields, the purchase it came with and the address of its official page (or none). */
final readonly class NewItem
{
    public function __construct(
        public ItemInput $item,
        public ?string $purchaseId = null,
        public ?string $officialLink = null,
    ) {
    }
}
