<?php

declare(strict_types=1);

namespace App\Application\DeleteCategory\Component;

use App\Application\DeleteCategory\Data\CategoryDeletion;
use App\Domain\Category;
use App\Domain\Inventory;
use App\Domain\Item;
use App\Domain\NotAllowed;
use App\Domain\NotFound;

/**
 * The category removed when no item (in use or gone) is in it; deleted items lose it. The store
 * can be down: that throws.
 */
final readonly class DeleteIt
{
    public function __construct(private Inventory $inventory)
    {
    }

    public function __invoke(CategoryDeletion $deletion): Category|NotAllowed|NotFound
    {
        $category = $this->inventory->category($deletion->id);
        if ($category === null) {
            return new NotFound($deletion->id, 'No such category');
        }
        $used = array_filter($this->inventory->items(), static fn (Item $i): bool => $i->categoryId === $category->id);
        if ($used !== []) {
            return new NotAllowed('CATEGORY_NOT_EMPTY', 'Items are in the category: move them first.');
        }
        $this->inventory->deleteCategory($category);

        return $category;
    }
}
