<?php

declare(strict_types=1);

namespace App\Application\ListCategories\Component;

use App\Application\ListCategories\Data\Categories;
use App\Application\ListCategories\Data\CategoriesQuery;
use App\Application\Views\InventoryViews;

/** The categories by name, with how many items each has. The store can be down: that throws. */
final readonly class CountCategories
{
    public function __construct(private InventoryViews $views)
    {
    }

    public function __invoke(CategoriesQuery $query): Categories
    {
        return new Categories($this->views->categories());
    }
}
