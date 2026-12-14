<?php

declare(strict_types=1);

namespace App\Application\RenameCategory\Component;

use App\Application\RenameCategory\Data\CategoryRename;
use App\Application\Shared\CategoryByName;
use App\Domain\Category;
use App\Domain\CategoryName;
use App\Domain\InvalidInput;
use App\Domain\Inventory;
use App\Domain\NotAllowed;
use App\Domain\NotFound;

/**
 * The category renamed and kept; a name another category has is refused (its own name in another
 * spelling is fine). The store can be down: that throws.
 */
final readonly class RenameIt
{
    public function __construct(private Inventory $inventory, private CategoryByName $categories)
    {
    }

    public function __invoke(CategoryRename $rename): Category|InvalidInput|NotAllowed|NotFound
    {
        $category = $this->inventory->category($rename->id);
        if ($category === null) {
            return new NotFound($rename->id, 'No such category');
        }
        $name = CategoryName::from($rename->name);
        if ($name instanceof InvalidInput) {
            return $name;
        }
        $other = $this->categories->find($name);
        if ($other !== null && $other->id !== $category->id) {
            return new NotAllowed('CATEGORY_EXISTS', 'There is a category of that name already.');
        }
        $renamed = $category->renamed($name);
        $this->inventory->saveCategory($renamed);

        return $renamed;
    }
}
