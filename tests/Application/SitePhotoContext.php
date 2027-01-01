<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ChooseSitePhoto\ChooseSitePhoto;
use App\Application\ChooseSitePhoto\Data\SitePhotoChoice;
use App\Application\RemoveItemEntry\Data\EntryRemoval;
use App\Application\RemoveItemEntry\Data\RemovedEntry;
use App\Application\RemoveItemEntry\RemoveItemEntry;
use App\Application\ShowItem\Data\ItemQuery;
use App\Application\ShowItem\ShowItem;
use App\Application\Views\ItemView;
use App\Domain\Entry;
use App\Domain\Item;
use App\Infrastructure\InMemory\InMemoryInventory;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** Steps about the photo of an item that visitors of the owner's site see. */
final class SitePhotoContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemoryInventory $inventory,
        private readonly LastResult $last,
    ) {
    }

    #[Given('the owner chose the photo :file of :item for the site')]
    public function chose(string $file, string $item): void
    {
        $this->choose($file, $item);
        Assert::isInstanceOf($this->last->value, Item::class);
    }

    #[When('the owner chooses the photo :file of :item for the site')]
    public function choose(string $file, string $item): void
    {
        $this->chooseFor($item, $file, $item);
    }

    #[When('the owner chooses for :item the photo :file of :other')]
    public function chooseFor(string $item, string $file, string $other): void
    {
        $this->run($item, $this->entry($file, $other));
    }

    #[When('the owner chooses no photo of :item for the site')]
    public function chooseNone(string $item): void
    {
        $this->run($item, null);
        Assert::isInstanceOf($this->last->value, Item::class);
    }

    #[When('the owner removes the file :file of :item')]
    public function remove(string $file, string $item): void
    {
        $this->last->value = $this->pipelines->run(
            RemoveItemEntry::class,
            new EntryRemoval($this->entry($file, $item)),
        );
        Assert::isInstanceOf($this->last->value, RemovedEntry::class);
    }

    #[Then('the photo of :item for the site is :file')]
    public function isChosen(string $item, string $file): void
    {
        $view = $this->pipelines->run(ShowItem::class, new ItemQuery($this->last->item($item)));
        Assert::isInstanceOf($view, ItemView::class);
        Assert::same($view->sitePhoto->file->name ?? '', $file);
    }

    private function run(string $item, ?string $entryId): void
    {
        $this->last->value = $this->pipelines->run(
            ChooseSitePhoto::class,
            new SitePhotoChoice($this->last->item($item), $entryId),
        );
    }

    private function entry(string $file, string $item): string
    {
        $id = $this->last->item($item);
        $entry = array_find(
            $this->inventory->entriesOf([$id])[$id] ?? [],
            static fn (Entry $entry): bool => $entry->file?->name === $file,
        );
        Assert::notNull($entry, "$item has no file $file");

        return $entry->id;
    }
}
