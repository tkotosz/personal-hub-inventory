<?php

declare(strict_types=1);

namespace App\Application\CreateItem\Data;

use App\Application\Shared\ItemInput;

/** The command: a new item's fields, the purchase it came with (or none), the matters to link it to. */
final readonly class NewItem
{
    /** @param list<string> $matterIds */
    public function __construct(public ItemInput $item, public ?string $purchaseId = null, public array $matterIds = [])
    {
    }
}
