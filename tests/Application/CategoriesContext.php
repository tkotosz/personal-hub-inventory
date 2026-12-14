<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\CreateCategory\CreateCategory;
use App\Application\CreateCategory\Data\NewCategory;
use App\Application\DeleteCategory\Data\CategoryDeletion;
use App\Application\DeleteCategory\DeleteCategory;
use App\Application\ListCategories\Data\Categories;
use App\Application\ListCategories\Data\CategoriesQuery;
use App\Application\ListCategories\ListCategories;
use App\Application\RenameCategory\Data\CategoryRename;
use App\Application\RenameCategory\RenameCategory;
use App\Application\Views\CategoryCount;
use App\Domain\Category;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use LogicException;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** Steps about the owner's categories. */
final class CategoriesContext implements Context
{
    public function __construct(private readonly Pipelines $pipelines, private readonly LastResult $last)
    {
    }

    #[Given('the owner created the category :name')]
    public function created(string $name): void
    {
        $this->create($name);
        Assert::isInstanceOf($this->last->value, Category::class);
    }

    #[When('the owner creates the category :name')]
    public function create(string $name): void
    {
        $this->last->value = $this->pipelines->run(CreateCategory::class, new NewCategory($name));
    }

    #[When('the owner renames the category :old to :new')]
    public function rename(string $old, string $new): void
    {
        $this->last->value = $this->pipelines->run(RenameCategory::class, new CategoryRename($this->id($old), $new));
    }

    #[When('the owner deletes the category :name')]
    public function delete(string $name): void
    {
        $this->last->value = $this->pipelines->run(DeleteCategory::class, new CategoryDeletion($this->id($name)));
    }

    #[Then('the categories are :list')]
    public function categories(string $list): void
    {
        Assert::same(implode(', ', array_map(
            static fn (CategoryCount $c): string => "{$c->category->name->asString()} ($c->itemCount)",
            $this->all(),
        )), $list);
    }

    private function id(string $name): string
    {
        foreach ($this->all() as $count) {
            if ($count->category->name->asString() === $name) {
                return $count->category->id;
            }
        }
        throw new LogicException("No category $name");
    }

    /** @return list<CategoryCount> */
    private function all(): array
    {
        $categories = $this->pipelines->run(ListCategories::class, new CategoriesQuery());
        Assert::isInstanceOf($categories, Categories::class);

        return $categories->categories;
    }
}
