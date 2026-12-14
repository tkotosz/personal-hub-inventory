<?php

declare(strict_types=1);

namespace App\Application\ListItems\Data;

use App\Application\Views\ItemFilter;

/** The query: a page of the items a filter takes, or of the deleted ones. */
final readonly class ItemsQuery
{
    /**
     * @param int<1, 100> $first
     * @param int<0, max> $offset
     */
    public function __construct(
        public ItemFilter $filter,
        public int $first = 20,
        public int $offset = 0,
        public bool $deleted = false,
    ) {
    }
}
