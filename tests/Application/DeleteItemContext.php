<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\AnswerReindex\AnswerReindex;
use App\Application\AnswerReindex\Data\ReindexAsked;
use App\Application\AnswerReindex\Data\Reindexed;
use App\Application\DeleteItem\Data\ItemDeletion;
use App\Application\DeleteItem\DeleteItem;
use App\Application\PurgeItems\Data\PurgeRound;
use App\Application\PurgeItems\PurgeItems;
use App\Application\RestoreItem\Data\ItemRestoration;
use App\Application\RestoreItem\RestoreItem;
use App\Domain\Item;
use App\Infrastructure\InMemory\InMemoryInventory;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** Steps about deleting, restoring and purging items, and search's reindex. */
final class DeleteItemContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemoryInventory $inventory,
        private readonly LastResult $last,
    ) {
    }

    #[Given('the owner deleted :name')]
    public function deleted(string $name): void
    {
        $this->delete($name);
        Assert::isInstanceOf($this->last->value, Item::class);
    }

    #[When('the owner deletes :name')]
    public function delete(string $name): void
    {
        $this->last->value = $this->pipelines->run(DeleteItem::class, new ItemDeletion($this->last->item($name)));
    }

    #[When('the owner restores :name')]
    public function restore(string $name): void
    {
        $this->last->value = $this->pipelines->run(RestoreItem::class, new ItemRestoration($this->last->item($name)));
    }

    #[When('the items deleted long ago are purged')]
    public function purge(): void
    {
        $this->last->value = $this->pipelines->run(PurgeItems::class, new PurgeRound());
    }

    #[Then(':name is purged')]
    public function purged(string $name): void
    {
        Assert::null($this->inventory->item($this->last->item($name)));
        Assert::inArray("inventory.item.purged {$this->last->item($name)}", $this->inventory->announced);
    }

    #[When('search asks for every document again')]
    public function reindex(): void
    {
        $this->last->value = $this->pipelines->run(AnswerReindex::class, new ReindexAsked('r1', null));
    }

    #[Then('the reindex is answered with :count document')]
    #[Then('the reindex is answered with :count documents')]
    public function reindexed(int $count): void
    {
        Assert::isInstanceOf($this->last->value, Reindexed::class);
        Assert::same($this->last->value->count, $count);
        Assert::inArray('inventory.searchReindex.completed r1', $this->inventory->announced);
    }
}
