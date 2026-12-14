<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\Category;
use App\Domain\DueReminder;
use App\Domain\Entry;
use App\Domain\Inventory;
use App\Domain\Item;
use App\Domain\Notification;
use App\Domain\Purchase;
use App\Domain\PurchaseFile;
use App\Domain\SearchDocument;
use App\Domain\Words;
use DateTimeImmutable;
use DateTimeZone;

/**
 * The inventory in memory: for the application tests. What a real store announces is listed
 * instead: `announced` (event type and subject), `notifications`, `searchDocuments` (the latest by
 * item id; null after a deletion) and `documentLog` (every one, in order).
 */
final class InMemoryInventory implements Inventory
{
    /** @var array<string, Item> */
    private array $items = [];

    /** @var array<string, Purchase> */
    private array $purchases = [];

    /** @var array<string, Category> */
    private array $categories = [];

    /** @var array<string, Entry> in the order added */
    private array $entries = [];

    /** @var array<string, PurchaseFile> in the order added */
    private array $purchaseFiles = [];

    /** @var list<array{string, string}> item id, matter id; in the order linked */
    private array $links = [];

    /** @var array<string, list<string>> by item id */
    private array $sent = [];

    /** @var list<string> `<type> <subject>` */
    public array $announced = [];

    /** @var list<Notification> */
    public array $notifications = [];

    /** @var array<string, array<string, mixed>|null> */
    public array $searchDocuments = [];

    /** @var list<array{string, array<string, mixed>|null}> every search document announced, in order (null: deleted) */
    public array $documentLog = [];

    public function __construct(private readonly DateTimeZone $zone = new DateTimeZone('Europe/Budapest'))
    {
    }

    public function item(string $id): ?Item
    {
        return $this->items[$id] ?? null;
    }

    public function items(): array
    {
        return array_values(array_filter($this->items, static fn (Item $i): bool => $i->deletedAt === null));
    }

    public function deletedItems(): array
    {
        $deleted = array_values(array_filter($this->items, static fn (Item $i): bool => $i->deletedAt !== null));
        usort($deleted, static fn (Item $a, Item $b): int => $b->deletedAt <=> $a->deletedAt);

        return $deleted;
    }

    public function addItem(Item $item, array $matterIds): void
    {
        $this->items[$item->id] = $item;
        foreach ($matterIds as $matterId) {
            $this->link($item->id, $matterId);
        }
        $this->announceItem($item, 'created');
    }

    public function saveItem(Item $item, string $event): void
    {
        $this->items[$item->id] = $item;
        $this->announceItem($item, $event);
    }

    public function purchase(string $id): ?Purchase
    {
        return $this->purchases[$id] ?? null;
    }

    public function purchases(): array
    {
        return array_values($this->purchases);
    }

    public function addPurchase(Purchase $purchase, array $items, array $matterIds): void
    {
        $this->purchases[$purchase->id] = $purchase;
        $this->announce('inventory.purchase.created', $purchase->id);
        foreach ($items as $item) {
            $this->addItem($item, $matterIds);
        }
    }

    public function savePurchase(Purchase $purchase): void
    {
        $this->purchases[$purchase->id] = $purchase;
        $this->announce('inventory.purchase.updated', $purchase->id);
        foreach ($this->items as $item) {
            if ($item->purchaseId === $purchase->id) {
                $this->document($item);
            }
        }
    }

    public function deletePurchase(Purchase $purchase, DateTimeImmutable $at): void
    {
        foreach ($this->items as $id => $item) {
            if ($item->purchaseId !== $purchase->id) {
                continue;
            }
            $this->items[$id] = $item->deletedAt === null
                ? $item->withoutPurchase($at)
                : $item->changed($item->facts, $item->categoryId, null, $item->updatedAt);
            if ($item->deletedAt === null) {
                $this->announceItem($this->items[$id], 'updated');
            }
        }
        $this->purchaseFiles = array_filter(
            $this->purchaseFiles,
            static fn (PurchaseFile $f): bool => $f->purchaseId !== $purchase->id,
        );
        unset($this->purchases[$purchase->id]);
        $this->announce('inventory.purchase.deleted', $purchase->id);
    }

    public function categories(): array
    {
        $categories = array_values($this->categories);
        usort(
            $categories,
            static fn (Category $a, Category $b): int => [$a->name->key(), $a->id] <=> [$b->name->key(), $b->id],
        );

        return $categories;
    }

    public function category(string $id): ?Category
    {
        return $this->categories[$id] ?? null;
    }

    public function saveCategory(Category $category): void
    {
        $this->categories[$category->id] = $category;
        foreach ($this->items as $item) {
            if ($item->categoryId === $category->id) {
                $this->document($item);
            }
        }
    }

    public function deleteCategory(Category $category): void
    {
        foreach ($this->items as $id => $item) {
            if ($item->categoryId === $category->id) {
                $this->items[$id] = $item->changed($item->facts, null, $item->purchaseId, $item->updatedAt);
            }
        }
        unset($this->categories[$category->id]);
    }

    public function entriesOf(array $itemIds): array
    {
        $byItem = [];
        foreach ($itemIds as $id) {
            $byItem[$id] = $this->entriesOfItem($id);
        }

        return $byItem;
    }

    public function entry(string $id): ?Entry
    {
        return $this->entries[$id] ?? null;
    }

    public function addEntry(Entry $entry, Item $touched): void
    {
        $this->entries[$entry->id] = $entry;
        $this->saveItem($touched, 'updated');
    }

    public function removeEntry(Entry $entry, Item $touched, DateTimeImmutable $at): void
    {
        unset($this->entries[$entry->id]);
        $this->saveItem($touched, 'updated');
    }

    public function purchaseFilesOf(array $purchaseIds): array
    {
        $byPurchase = [];
        foreach ($purchaseIds as $id) {
            $byPurchase[$id] = array_values(array_filter(
                $this->purchaseFiles,
                static fn (PurchaseFile $f): bool => $f->purchaseId === $id,
            ));
        }

        return $byPurchase;
    }

    public function purchaseFile(string $id): ?PurchaseFile
    {
        return $this->purchaseFiles[$id] ?? null;
    }

    public function addPurchaseFile(PurchaseFile $file, Purchase $touched): void
    {
        $this->purchaseFiles[$file->id] = $file;
        $this->purchases[$touched->id] = $touched;
        $this->announce('inventory.purchase.updated', $touched->id);
    }

    public function removePurchaseFile(PurchaseFile $file, Purchase $touched): void
    {
        unset($this->purchaseFiles[$file->id]);
        $this->purchases[$touched->id] = $touched;
        $this->announce('inventory.purchase.updated', $touched->id);
    }

    public function mattersOf(array $itemIds): array
    {
        $byItem = [];
        foreach ($itemIds as $id) {
            $byItem[$id] = [];
        }
        foreach ($this->links as [$itemId, $matterId]) {
            if (isset($byItem[$itemId])) {
                $byItem[$itemId][] = $matterId;
            }
        }

        return $byItem;
    }

    public function itemsOfMatter(string $matterId): array
    {
        $ids = [];
        foreach ($this->links as [$itemId, $linked]) {
            if ($linked === $matterId) {
                $ids[] = $itemId;
            }
        }

        return $ids;
    }

    public function linkMatter(string $itemId, string $matterId): bool
    {
        if (!$this->link($itemId, $matterId)) {
            return false;
        }
        $this->announce('inventory.item.updated', $itemId);

        return true;
    }

    public function unlinkMatter(string $itemId, string $matterId): bool
    {
        $before = count($this->links);
        $this->links = array_values(array_filter(
            $this->links,
            static fn (array $l): bool => $l !== [$itemId, $matterId],
        ));
        if (count($this->links) === $before) {
            return false;
        }
        $this->announce('inventory.item.updated', $itemId);

        return true;
    }

    public function sentReminders(string $itemId): array
    {
        return $this->sent[$itemId] ?? [];
    }

    public function remind(DueReminder $reminder): bool
    {
        if (in_array($reminder->key(), $this->sent[$reminder->itemId] ?? [], true)) {
            return false;
        }
        $this->sent[$reminder->itemId][] = $reminder->key();
        $this->notifications[] = $reminder->notification;
        $this->announce('inventory.notification.requested', $reminder->itemId);

        return true;
    }

    public function reindex(string $reindexId): int
    {
        $count = 0;
        foreach ($this->items() as $item) {
            $this->document($item);
            ++$count;
        }
        $this->announce('inventory.searchReindex.completed', $reindexId);

        return $count;
    }

    public function purge(DateTimeImmutable $deletedBefore): int
    {
        $count = 0;
        foreach ($this->items as $id => $item) {
            if ($item->deletedAt !== null && $item->deletedAt < $deletedBefore) {
                unset($this->items[$id], $this->sent[$id], $this->searchDocuments[$id]);
                $this->entries = array_filter($this->entries, static fn (Entry $e): bool => $e->itemId !== $id);
                $this->links = array_values(array_filter($this->links, static fn (array $l): bool => $l[0] !== $id));
                $this->announce('inventory.item.purged', $id);
                ++$count;
            }
        }

        return $count;
    }

    /** The words of an item's search document, for the tests (empty when it has none). */
    public function documentWords(string $itemId): string
    {
        $document = $this->searchDocuments[$itemId] ?? null;

        return $document === null ? '' : Words::fold(implode(' ', array_map(
            static fn (mixed $v): string => is_string($v) ? $v : (is_array($v) ? implode(' ', array_filter(
                $v,
                is_string(...),
            )) : ''),
            $document,
        )));
    }

    /** @return list<Entry> */
    private function entriesOfItem(string $itemId): array
    {
        return array_values(array_filter($this->entries, static fn (Entry $e): bool => $e->itemId === $itemId));
    }

    private function link(string $itemId, string $matterId): bool
    {
        if (in_array([$itemId, $matterId], $this->links, true)) {
            return false;
        }
        $this->links[] = [$itemId, $matterId];

        return true;
    }

    private function announceItem(Item $item, string $event): void
    {
        $this->announce("inventory.item.$event", $item->id);
        $this->document($item);
    }

    private function document(Item $item): void
    {
        if ($item->deletedAt !== null) {
            $this->searchDocuments[$item->id] = null;
            $this->documentLog[] = [$item->id, null];
            $this->announce('inventory.searchDocument.deleted', $item->id);

            return;
        }
        $this->searchDocuments[$item->id] = SearchDocument::of(
            $item,
            $item->categoryId === null ? null : $this->category($item->categoryId),
            $item->purchaseId === null ? null : $this->purchase($item->purchaseId),
            $this->entriesOfItem($item->id),
            $this->zone,
        )->data();
        $this->documentLog[] = [$item->id, $this->searchDocuments[$item->id]];
        $this->announce('inventory.searchDocument.updated', $item->id);
    }

    private function announce(string $type, string $subject): void
    {
        $this->announced[] = "$type $subject";
    }
}
