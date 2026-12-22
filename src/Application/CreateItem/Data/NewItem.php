<?php

declare(strict_types=1);

namespace App\Application\CreateItem\Data;

use App\Application\Shared\ItemInput;

/** The command: a new item's fields, and the purchase it came with (or none). */
final readonly class NewItem
{
    public function __construct(public ItemInput $item, public ?string $purchaseId = null)
    {
    }
}
