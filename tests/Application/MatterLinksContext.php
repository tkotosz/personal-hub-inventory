<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ItemsOfMatter\Data\MatterItems;
use App\Application\ItemsOfMatter\Data\MatterItemsQuery;
use App\Application\ItemsOfMatter\ItemsOfMatter;
use App\Application\LinkItemMatter\Data\MatterLinking;
use App\Application\LinkItemMatter\LinkItemMatter;
use App\Application\ShowItem\Data\ItemQuery;
use App\Application\ShowItem\ShowItem;
use App\Application\UnlinkItemMatter\UnlinkItemMatter;
use App\Application\Views\ItemView;
use App\Domain\Item;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** Steps about the links between items and matters (each matter a made-up id by its title). */
final class MatterLinksContext implements Context
{
    public function __construct(private readonly Pipelines $pipelines, private readonly LastResult $last)
    {
    }

    #[Given('the owner linked :name to the matter :matter')]
    public function linked(string $name, string $matter): void
    {
        $this->link($name, $matter);
        Assert::isInstanceOf($this->last->value, Item::class);
    }

    #[When('the owner links :name to the matter :matter')]
    public function link(string $name, string $matter): void
    {
        $this->linkId($name, $this->last->matter($matter));
    }

    #[When('the owner links :name to the matter id :id')]
    public function linkId(string $name, string $id): void
    {
        $this->last->value = $this->pipelines->run(
            LinkItemMatter::class,
            new MatterLinking($this->last->item($name), $id),
        );
    }

    #[When('the owner unlinks :name from the matter :matter')]
    public function unlink(string $name, string $matter): void
    {
        $this->last->value = $this->pipelines->run(
            UnlinkItemMatter::class,
            new MatterLinking($this->last->item($name), $this->last->matter($matter)),
        );
    }

    #[Then('the items of the matter :matter are :names')]
    public function itemsOf(string $matter, string $names): void
    {
        $items = $this->pipelines->run(ItemsOfMatter::class, new MatterItemsQuery($this->last->matter($matter)));
        Assert::isInstanceOf($items, MatterItems::class);
        Assert::same(implode(', ', array_map(
            static fn (ItemView $v): string => $v->item->facts->name->asString(),
            $items->items,
        )), $names);
    }

    #[Then(':name is linked to the matters :matters')]
    public function linkedTo(string $name, string $matters): void
    {
        $view = $this->pipelines->run(ShowItem::class, new ItemQuery($this->last->item($name)));
        Assert::isInstanceOf($view, ItemView::class);
        $titles = array_flip($this->last->matters);
        $linked = array_map(static fn (string $id): string => $titles[$id] ?? $id, $view->matterIds);
        Assert::same(implode(', ', $linked), $matters);
    }
}
