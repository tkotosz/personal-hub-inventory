<?php

declare(strict_types=1);

namespace App\Application\UpdateItem\Data;

use App\Application\Shared\ItemInput;

/**
 * The command: the item to change, the fields named in `given` (each a field of `ItemInput`,
 * `purchaseId` or `officialLink`, an address) taken from `change` (a field given as null is
 * cleared), the others left as they are.
 */
final readonly class ItemChange
{
    /** @param list<string> $given */
    public function __construct(
        public string $id,
        public ItemInput $change,
        public array $given,
        public ?string $purchaseId = null,
        public ?string $officialLink = null,
    ) {
    }
}
