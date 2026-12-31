<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\CreateItem\CreateItem;
use App\Application\CreateItem\Data\NewItem;
use App\Application\UpdateItem\Data\ItemChange;
use App\Application\UpdateItem\UpdateItem;
use App\Domain\Item;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Given;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** Steps about adding an item and changing its fields. */
final class AddItemContext implements Context
{
    public function __construct(private readonly Pipelines $pipelines, private readonly LastResult $last)
    {
    }

    #[When('the owner adds the item :name')]
    public function add(string $name): void
    {
        $this->create(['name' => $name]);
    }

    #[When('the owner adds the item :name with:')]
    public function addWith(string $name, TableNode $fields): void
    {
        $this->create(['name' => $name, ...InventoryContext::fields($fields)]);
    }

    #[When('the owner changes :name with:')]
    public function change(string $name, TableNode $fields): void
    {
        $given = InventoryContext::fields($fields);
        $this->last->value = $this->pipelines->run(UpdateItem::class, new ItemChange(
            $this->last->item($name),
            Rows::change($given),
            array_keys($given),
            officialLink: ($given['officialLink'] ?? '') ?: null,
        ));
    }

    #[Given('the owner changed :name with:')]
    public function changed(string $name, TableNode $fields): void
    {
        $this->change($name, $fields);
        Assert::isInstanceOf($this->last->value, Item::class);
    }

    /** @param array<string, string> $row */
    private function create(array $row): void
    {
        $item = $this->pipelines->run(CreateItem::class, new NewItem(
            Rows::item($row),
            officialLink: ($row['officialLink'] ?? '') ?: null,
        ));
        $this->last->value = $item;
        if ($item instanceof Item) {
            $this->last->items[$item->facts->name->asString()] = $item->id;
        }
    }
}
