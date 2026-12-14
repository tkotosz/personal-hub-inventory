<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ListItems\Data\ItemsQuery;
use App\Application\ListItems\ListItems;
use App\Application\ListLocations\Data\Locations;
use App\Application\ListLocations\Data\LocationsQuery;
use App\Application\ListLocations\ListLocations;
use App\Application\ListCategories\Data\Categories;
use App\Application\ListCategories\Data\CategoriesQuery;
use App\Application\ListCategories\ListCategories;
use App\Application\ShowDeadlines\Data\Deadlines;
use App\Application\ShowDeadlines\Data\DeadlinesQuery;
use App\Application\ShowDeadlines\ShowDeadlines;
use App\Application\ShowSpending\Data\Spending;
use App\Application\ShowSpending\Data\SpendingQuery;
use App\Application\ShowSpending\ShowSpending;
use App\Application\Views\ItemDeadline;
use App\Application\Views\ItemFilter;
use App\Application\Views\ItemPage;
use App\Application\Views\ItemStatusFilter;
use App\Application\Views\LocationCount;
use App\Application\Views\SpendingGroup;
use App\Domain\Money;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** Steps about what the owner reads: finding items, the locations, the deadlines and the spending. */
final class ReadingContext implements Context
{
    public function __construct(private readonly Pipelines $pipelines, private readonly LastResult $last)
    {
    }

    #[When('the owner looks for :words')]
    public function lookFor(string $words): void
    {
        $this->list(new ItemFilter(status: ItemStatusFilter::Any, query: $words));
    }

    #[When('the owner lists the items at :location')]
    public function at(string $location): void
    {
        $this->list(new ItemFilter(location: $location));
    }

    #[When('the owner lists the items in the category :name')]
    public function inCategory(string $name): void
    {
        $categories = $this->pipelines->run(ListCategories::class, new CategoriesQuery());
        Assert::isInstanceOf($categories, Categories::class);
        $id = null;
        foreach ($categories->categories as $count) {
            $id = $count->category->name->asString() === $name ? $count->category->id : $id;
        }
        Assert::notNull($id, "No category $name");
        $this->list(new ItemFilter(categoryId: $id));
    }

    #[Then('the items found are :names')]
    public function found(string $names): void
    {
        Assert::notNull($this->last->page);
        Assert::same(InventoryContext::names($this->last->page), $names);
    }

    #[Then('the locations are :list')]
    public function locations(string $list): void
    {
        $locations = $this->pipelines->run(ListLocations::class, new LocationsQuery());
        Assert::isInstanceOf($locations, Locations::class);
        Assert::same(implode(', ', array_map(
            static fn (LocationCount $l): string => "$l->name ($l->itemCount)",
            $locations->locations,
        )), $list);
    }

    #[When('the owner looks at the deadlines within :days days')]
    public function deadlines(int $days): void
    {
        $this->last->value = $this->pipelines->run(ShowDeadlines::class, new DeadlinesQuery($days));
    }

    #[Then('the deadlines are:')]
    public function deadlinesAre(TableNode $expected): void
    {
        Assert::isInstanceOf($this->last->value, Deadlines::class);
        Assert::same(array_map(static fn (ItemDeadline $d): array => [
            'kind' => $d->kind->value,
            'date' => $d->date->iso,
            'daysLeft' => (string) $d->daysLeft,
            'item' => $d->item->item->facts->name->asString(),
        ], $this->last->value->deadlines), $expected->getColumnsHash());
    }

    #[When('the owner looks at the spending by category')]
    public function byCategory(): void
    {
        $this->last->value = $this->pipelines->run(ShowSpending::class, new SpendingQuery('CATEGORY'));
    }

    #[When('the owner looks at the spending by year')]
    public function byYear(): void
    {
        $this->last->value = $this->pipelines->run(ShowSpending::class, new SpendingQuery('YEAR'));
    }

    #[When('the owner looks at the spending by year from :from to :to')]
    public function byYearBetween(string $from, string $to): void
    {
        $this->last->value = $this->pipelines->run(ShowSpending::class, new SpendingQuery('YEAR', $from, $to));
    }

    #[Then('the spending is:')]
    public function spendingIs(TableNode $expected): void
    {
        Assert::isInstanceOf($this->last->value, Spending::class);
        Assert::same(array_map(static fn (SpendingGroup $g): array => [
            'group' => $g->category?->name->asString() ?? ($g->year === null ? '' : (string) $g->year),
            'totals' => implode(' + ', array_map(
                static fn (Money $m): string => "{$m->decimal()} {$m->currency->code}",
                $g->totals,
            )),
            'items' => (string) $g->itemCount,
        ], $this->last->value->groups), $expected->getColumnsHash());
    }

    private function list(ItemFilter $filter): void
    {
        $page = $this->pipelines->run(ListItems::class, new ItemsQuery($filter, 100));
        Assert::isInstanceOf($page, ItemPage::class);
        $this->last->page = $page;
    }
}
