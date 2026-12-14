<?php

declare(strict_types=1);

namespace App\Application\ListCategories;

use App\Application\ListCategories\Component\CountCategories;
use App\Application\ListCategories\Data\Categories;
use App\Application\ListCategories\Data\CategoriesQuery;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case that only reads: the owner's categories, with their items counted. */
final readonly class ListCategories
{
    /** @return Pipeline<CategoriesQuery, Categories, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(CategoriesQuery::class, 'List categories')
            ->pipe(CountCategories::class);
    }
}
