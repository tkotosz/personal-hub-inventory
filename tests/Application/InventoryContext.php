<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\CreateItem\CreateItem;
use App\Application\CreateItem\Data\NewItem;
use App\Application\ListItems\Data\ItemsQuery;
use App\Application\ListItems\ListItems;
use App\Application\MarkItemGone\Data\Going;
use App\Application\MarkItemGone\MarkItemGone;
use App\Application\ShowItem\Data\ItemQuery;
use App\Application\ShowItem\ShowItem;
use App\Application\Views\ItemFilter;
use App\Application\Views\ItemPage;
use App\Application\Views\ItemStatusFilter;
use App\Application\Views\ItemView;
use App\Domain\InvalidInput;
use App\Domain\Item;
use App\Domain\Money;
use App\Domain\NotAllowed;
use App\Domain\NotFound;
use App\Domain\Words;
use App\Infrastructure\InMemory\InMemoryInventory;
use App\Tests\Support\TestClock;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Given;
use Behat\Step\Then;
use LogicException;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/**
 * Steps more than one feature uses: the time, items the owner has, what was refused, an item's
 * fields, its search document, what was announced, and the lists of items in use, gone and
 * deleted.
 */
final class InventoryContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemoryInventory $inventory,
        private readonly TestClock $clock,
        private readonly LastResult $last,
    ) {
    }

    /** @param non-empty-string $moment */
    #[Given('today is :moment')]
    public function todayIs(string $moment): void
    {
        $this->clock->set($moment);
    }

    /** @param non-empty-string $moment */
    #[Given('now is :moment')]
    public function nowIs(string $moment): void
    {
        $this->clock->set($moment);
    }

    #[Given('the owner has the item :name')]
    public function hasItem(string $name): void
    {
        $this->add(['name' => $name]);
    }

    #[Given('the owner has the item :name with:')]
    public function hasItemWith(string $name, TableNode $fields): void
    {
        $this->add(['name' => $name, ...self::fields($fields)]);
    }

    #[Given('the owner has these items:')]
    public function hasItems(TableNode $items): void
    {
        foreach ($items->getColumnsHash() as $row) {
            $this->add($row);
        }
    }

    #[Then('it is refused with :code')]
    public function refused(string $code): void
    {
        $value = $this->last->value;
        Assert::isInstanceOf($value, InvalidInput::class, 'Not refused: ' . get_debug_type($value));
        Assert::same($value->code, $code, $value->message);
    }

    #[Then('it is refused at :path with :code')]
    public function refusedAt(string $path, string $code): void
    {
        $this->refused($code);
        Assert::isInstanceOf($this->last->value, InvalidInput::class);
        Assert::same(implode('.', $this->last->value->path), $path);
    }

    #[Then('it is not allowed with :code')]
    public function notAllowed(string $code): void
    {
        Assert::isInstanceOf($this->last->value, NotAllowed::class, 'Allowed: ' . get_debug_type($this->last->value));
        Assert::same($this->last->value->code, $code);
    }

    #[Then('it is not found')]
    public function notFound(): void
    {
        Assert::isInstanceOf($this->last->value, NotFound::class);
    }

    #[Then(':name has :field :value')]
    public function has(string $name, string $field, string $value): void
    {
        $view = $this->view($name);
        $facts = $view->item->facts;
        $money = static fn (?Money $m): string => $m === null ? '' : $m->decimal() . ' ' . $m->currency->code;
        $actual = match ($field) {
            'brand' => $facts->brand,
            'model' => $facts->model,
            'details' => $facts->details,
            'serialNumber' => $facts->serialNumber,
            'quantity' => (string) $facts->quantity,
            'category' => $view->category?->name->asString(),
            'location' => $facts->location,
            'acquired' => $facts->acquired->value,
            'acquiredOn' => $facts->acquiredOn?->asString(),
            'price' => $money($facts->price),
            'warrantyUntil' => $facts->warrantyUntil?->iso,
            'warrantyNote' => $facts->warrantyNote,
            'returnBy' => $facts->returnBy?->iso,
            'weight' => $facts->weight === null ? '' : "{$facts->weight->grams} {$facts->weight->from->value}",
            'about' => $facts->about,
            'officialLink' => $view->officialLink?->url,
            'status' => $view->item->status->value,
            'goneOn' => $view->item->goneOn?->iso,
            'goneAmount' => $money($view->item->goneAmount),
            'purchase' => $view->purchase?->facts->shop,
            default => throw new LogicException("No field $field"),
        };
        Assert::same($actual ?? '', $value, "$name's $field");
    }

    #[Then('the search document of :name says :words')]
    public function documentSays(string $name, string $words): void
    {
        $document = $this->inventory->documentWords($this->last->item($name));
        Assert::contains($document, Words::fold($words), "Not in the search document: $document");
    }

    #[Then('the search document of :name is gone')]
    public function documentGone(string $name): void
    {
        Assert::keyExists($this->inventory->searchDocuments, $this->last->item($name));
        Assert::null($this->inventory->searchDocuments[$this->last->item($name)]);
    }

    #[Then(':type was announced for :name')]
    public function announcedFor(string $type, string $name): void
    {
        Assert::inArray("$type {$this->last->item($name)}", $this->inventory->announced);
    }

    #[Then(':type was announced')]
    public function announced(string $type): void
    {
        $types = array_map(static fn (string $a): string => explode(' ', $a)[0], $this->inventory->announced);
        Assert::inArray($type, $types);
    }

    #[Then('the items in use are :names')]
    public function inUse(string $names): void
    {
        $this->listed(new ItemFilter(), $names);
    }

    #[Then('the gone items are :names')]
    public function goneItems(string $names): void
    {
        $this->listed(new ItemFilter(status: ItemStatusFilter::Gone), $names);
    }

    #[Then('the deleted items are :names')]
    public function deletedItems(string $names): void
    {
        $page = $this->pipelines->run(ListItems::class, new ItemsQuery(new ItemFilter(), 100, 0, true));
        Assert::isInstanceOf($page, ItemPage::class);
        Assert::same(self::names($page), $names);
    }

    #[Then('the items found by :words are :names')]
    public function foundBy(string $words, string $names): void
    {
        $this->listed(new ItemFilter(status: ItemStatusFilter::Any, query: $words), $names);
    }

    /** The names of a page's items, as the scenarios write them: `Pedals, Chain`, or nothing. */
    public static function names(ItemPage $page): string
    {
        return implode(', ', array_map(
            static fn (ItemView $v): string => $v->item->facts->name->asString(),
            $page->items,
        ));
    }

    /**
     * A two-column table of fields and values.
     *
     * @return array<string, string>
     */
    public static function fields(TableNode $table): array
    {
        $fields = [];
        foreach ($table->getRows() as $row) {
            $fields[trim($row[0] ?? '')] = trim($row[1] ?? '');
        }

        return $fields;
    }

    private function view(string $name): ItemView
    {
        $view = $this->pipelines->run(ShowItem::class, new ItemQuery($this->last->item($name)));
        Assert::isInstanceOf($view, ItemView::class);

        return $view;
    }

    private function listed(ItemFilter $filter, string $names): void
    {
        $page = $this->pipelines->run(ListItems::class, new ItemsQuery($filter, 100));
        Assert::isInstanceOf($page, ItemPage::class);
        Assert::same(self::names($page), $names);
    }

    /**
     * An item made from a row; a `status` column marks it gone (today), with the `amount` given.
     *
     * @param array<string, string> $row
     */
    private function add(array $row): void
    {
        $item = $this->pipelines->run(CreateItem::class, new NewItem(Rows::item($row)));
        Assert::isInstanceOf($item, Item::class, 'Not added: ' . var_export($item, true));
        $this->last->items[$item->facts->name->asString()] = $item->id;
        if (($row['status'] ?? '') !== '') {
            $gone = $this->pipelines->run(
                MarkItemGone::class,
                new Going($item->id, $row['status'], null, Rows::money(($row['amount'] ?? '') ?: null)),
            );
            Assert::isInstanceOf($gone, Item::class, 'Not gone: ' . var_export($gone, true));
        }
    }
}
