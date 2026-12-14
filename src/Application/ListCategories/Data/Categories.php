<?php

declare(strict_types=1);

namespace App\Application\ListCategories\Data;

use App\Application\Views\CategoryCount;

/** The result: the categories by name. */
final readonly class Categories
{
    /** @param list<CategoryCount> $categories */
    public function __construct(
        public array $categories,
    ) {
    }
}
