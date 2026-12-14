<?php

declare(strict_types=1);

namespace App\Application\Shared;

use App\Domain\Category;
use App\Domain\CategoryName;
use App\Domain\Ids;
use App\Domain\Inventory;
use RuntimeException;

/**
 * The category an item names: the one of that name (case and accents ignored), or a new one
 * kept now, spelled as given.
 */
final readonly class CategoryByName
{
    public function __construct(private Inventory $inventory, private Ids $ids)
    {
    }

    /** @throws RuntimeException the store is down */
    public function idFor(?CategoryName $name): ?string
    {
        if ($name === null) {
            return null;
        }
        $known = $this->find($name);
        if ($known !== null) {
            return $known->id;
        }
        $category = new Category($this->ids->next(), $name);
        $this->inventory->saveCategory($category);

        return $category->id;
    }

    /** @throws RuntimeException the store is down */
    public function find(CategoryName $name): ?Category
    {
        foreach ($this->inventory->categories() as $category) {
            if ($category->name->key() === $name->key()) {
                return $category;
            }
        }

        return null;
    }
}
