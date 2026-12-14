<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\AddPurchaseFile\AddPurchaseFile;
use App\Application\AddPurchaseFile\Data\NewPurchaseFile;
use App\Application\CreatePurchase\CreatePurchase;
use App\Application\CreatePurchase\Data\NewPurchase;
use App\Application\DeletePurchase\Data\PurchaseDeletion;
use App\Application\DeletePurchase\DeletePurchase;
use App\Application\ListPurchases\Data\PurchasesQuery;
use App\Application\ListPurchases\ListPurchases;
use App\Application\ShowItem\Data\ItemQuery;
use App\Application\ShowItem\ShowItem;
use App\Application\UpdatePurchase\Data\PurchaseChange;
use App\Application\UpdatePurchase\UpdatePurchase;
use App\Application\Views\ItemView;
use App\Application\Views\PurchasePage;
use App\Application\Views\PurchaseView;
use App\Domain\Purchase;
use App\Domain\PurchaseFile;
use App\Infrastructure\InMemory\InMemoryInventory;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** Steps about purchases: added with their items, changed, deleted, their files. */
final class PurchasesContext implements Context
{
    /** @var array<string, string> the purchase's fields the next step adds it with */
    private array $purchase = [];

    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemoryInventory $inventory,
        private readonly LastResult $last,
    ) {
    }

    #[When('the owner adds a purchase from :shop on :day with:')]
    public function purchaseWith(string $shop, string $day, TableNode $fields): void
    {
        $this->purchase = ['shop' => $shop, 'orderedOn' => $day, ...InventoryContext::fields($fields)];
    }

    #[When('with these items:')]
    public function withItems(TableNode $items): void
    {
        $this->add($this->purchase, $items, []);
    }

    #[When('the owner adds a purchase from :shop on :day with these items:')]
    public function purchaseWithItems(string $shop, string $day, TableNode $items): void
    {
        $this->add(['shop' => $shop, 'orderedOn' => $day], $items, []);
    }

    #[Given('the owner bought from :shop on :day:')]
    public function bought(string $shop, string $day, TableNode $items): void
    {
        $this->purchaseWithItems($shop, $day, $items);
        Assert::isInstanceOf($this->last->value, Purchase::class);
    }

    #[When('the owner adds a purchase from :shop on :day for the matter :matter with these items:')]
    public function purchaseForMatter(string $shop, string $day, string $matter, TableNode $items): void
    {
        $this->add(['shop' => $shop, 'orderedOn' => $day], $items, [$this->last->matter($matter)]);
    }

    #[When('the owner changes the purchase with:')]
    public function change(TableNode $fields): void
    {
        $given = InventoryContext::fields($fields);
        $this->last->value = $this->pipelines->run(UpdatePurchase::class, new PurchaseChange(
            $this->current(),
            Rows::purchase(['shop' => '', ...$given]),
            array_keys($given),
        ));
    }

    #[When('the owner deletes the purchase')]
    public function delete(): void
    {
        $this->last->value = $this->pipelines->run(DeletePurchase::class, new PurchaseDeletion($this->current()));
    }

    #[When('the owner adds the invoice :name to the purchase')]
    public function addInvoice(string $name): void
    {
        $this->last->value = $this->pipelines->run(AddPurchaseFile::class, new NewPurchaseFile(
            $this->current(),
            '01a27107-0000-7000-8000-00000000f001',
            "inventory/purchases/{$this->current()}/$name",
            $name,
            'application/pdf',
            48211,
        ));
    }

    #[Then('the purchase from :shop has the items :names')]
    public function hasItems(string $shop, string $names): void
    {
        Assert::same(implode(', ', array_map(
            static fn (ItemView $v): string => $v->item->facts->name->asString(),
            $this->purchaseFrom($shop)->items,
        )), $names);
    }

    #[Then('the purchase from :shop has the files :names')]
    public function hasFiles(string $shop, string $names): void
    {
        Assert::same(implode(', ', array_map(
            static fn (PurchaseFile $f): string => $f->file->name,
            $this->purchaseFrom($shop)->files,
        )), $names);
    }

    #[Then(':name shows the purchase\'s file :file')]
    public function showsFile(string $name, string $file): void
    {
        $view = $this->pipelines->run(ShowItem::class, new ItemQuery($this->last->item($name)));
        Assert::isInstanceOf($view, ItemView::class);
        Assert::same(array_map(static fn (PurchaseFile $f): string => $f->file->name, $view->purchaseFiles), [$file]);
    }

    #[Then('there are no purchases')]
    public function none(): void
    {
        Assert::same($this->inventory->purchases(), []);
    }

    /**
     * @param array<string, string> $purchase
     * @param list<string> $matterIds
     */
    private function add(array $purchase, TableNode $items, array $matterIds): void
    {
        $rows = $items->getColumnsHash();
        $made = $this->pipelines->run(CreatePurchase::class, new NewPurchase(
            Rows::purchase($purchase),
            array_map(Rows::item(...), $rows),
            $matterIds,
        ));
        $this->last->value = $made;
        if ($made instanceof Purchase) {
            $this->last->purchaseId = $made->id;
            foreach ($this->inventory->items() as $item) {
                if ($item->purchaseId === $made->id) {
                    $this->last->items[$item->facts->name->asString()] = $item->id;
                }
            }
        }
    }

    private function purchaseFrom(string $shop): PurchaseView
    {
        $page = $this->pipelines->run(ListPurchases::class, new PurchasesQuery($shop));
        Assert::isInstanceOf($page, PurchasePage::class);
        Assert::count($page->purchases, 1);

        return $page->purchases[0];
    }

    private function current(): string
    {
        Assert::notNull($this->last->purchaseId, 'No purchase yet');

        return $this->last->purchaseId;
    }
}
