<?php

declare(strict_types=1);

namespace App\Application\CreateCategory;

use App\Application\CreateCategory\Component\KeepNewCategory;
use App\Application\CreateCategory\Data\NewCategory;
use App\Domain\Category;
use App\Domain\InvalidInput;
use App\Domain\NotAllowed;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a new category in the owner's list. */
final readonly class CreateCategory
{
    /** @return Pipeline<NewCategory, Category, InvalidInput|NotAllowed|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(NewCategory::class, 'Create category')
            ->pipe(KeepNewCategory::class);
    }
}
