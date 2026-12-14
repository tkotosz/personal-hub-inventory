<?php

declare(strict_types=1);

namespace App\Application\DeleteCategory;

use App\Application\DeleteCategory\Component\DeleteIt;
use App\Application\DeleteCategory\Data\CategoryDeletion;
use App\Domain\Category;
use App\Domain\NotAllowed;
use App\Domain\NotFound;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: an empty category deleted. */
final readonly class DeleteCategory
{
    /** @return Pipeline<CategoryDeletion, Category, NotAllowed|NotFound|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(CategoryDeletion::class, 'Delete category')
            ->pipe(DeleteIt::class);
    }
}
