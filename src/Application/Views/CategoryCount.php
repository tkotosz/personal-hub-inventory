<?php

declare(strict_types=1);

namespace App\Application\Views;

use App\Domain\Category;

/** A category and how many items (not deleted) are in it, and how many of them are in use. */
final readonly class CategoryCount
{
    public function __construct(public Category $category, public int $itemCount, public int $inUseCount)
    {
    }
}
