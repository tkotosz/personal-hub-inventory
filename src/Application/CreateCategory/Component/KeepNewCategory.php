<?php

declare(strict_types=1);

namespace App\Application\CreateCategory\Component;

use App\Application\CreateCategory\Data\NewCategory;
use App\Application\Shared\CategoryByName;
use App\Domain\Category;
use App\Domain\CategoryName;
use App\Domain\Ids;
use App\Domain\InvalidInput;
use App\Domain\Inventory;
use App\Domain\NotAllowed;

/** The category kept; a name in use (case and accents ignored) is refused. The store can be down: that throws. */
final readonly class KeepNewCategory
{
    public function __construct(private Inventory $inventory, private Ids $ids, private CategoryByName $categories)
    {
    }

    public function __invoke(NewCategory $new): Category|InvalidInput|NotAllowed
    {
        $name = CategoryName::from($new->name);
        if ($name instanceof InvalidInput) {
            return $name;
        }
        if ($this->categories->find($name) !== null) {
            return new NotAllowed('CATEGORY_EXISTS', 'There is a category of that name already.');
        }
        $category = new Category($this->ids->next(), $name);
        $this->inventory->saveCategory($category);

        return $category;
    }
}
