<?php

declare(strict_types=1);

namespace App\Application\ItemsOfMatter\Data;

use App\Application\Views\ItemView;

/** The result: the items linked to the matter. */
final readonly class MatterItems
{
    /** @param list<ItemView> $items */
    public function __construct(
        public array $items,
    ) {
    }
}
