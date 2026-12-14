<?php

declare(strict_types=1);

namespace App\Application\RenameCategory;

use App\Application\RenameCategory\Component\RenameIt;
use App\Application\RenameCategory\Data\CategoryRename;
use App\Domain\Category;
use App\Domain\InvalidInput;
use App\Domain\NotAllowed;
use App\Domain\NotFound;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a category renamed (its items' search documents follow). */
final readonly class RenameCategory
{
    /** @return Pipeline<CategoryRename, Category, InvalidInput|NotAllowed|NotFound|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(CategoryRename::class, 'Rename category')
            ->pipe(RenameIt::class);
    }
}
