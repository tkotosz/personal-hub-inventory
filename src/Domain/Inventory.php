<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use RuntimeException;

/**
 * Where the items, purchases, categories, entries, purchase files and links to matters are kept.
 * Every change is announced in the same transaction: `inventory.item.<event>` and
 * `inventory.purchase.<event>` (thin, the id), and the search document of each item whose words
 * changed (`inventory.searchDocument.updated`, or `.deleted` for a deleted item). It can be down,
 * as a database can: that throws.
 */
interface Inventory
{
    /**
     * An item by id, a deleted one too; null when there is none.
     *
     * @throws RuntimeException
     */
    public function item(string $id): ?Item;

    /**
     * Every item not deleted (in use and gone).
     *
     * @return list<Item>
     * @throws RuntimeException
     */
    public function items(): array;

    /**
     * The deleted items, the latest deleted first.
     *
     * @return list<Item>
     * @throws RuntimeException
     */
    public function deletedItems(): array;

    /**
     * Keeps a new item, with the matters it is linked to, and announces it
     * (`inventory.item.created`, its search document).
     *
     * @param list<string> $matterIds
     * @throws RuntimeException
     */
    public function addItem(Item $item, array $matterIds): void;

    /**
     * Keeps a changed item and announces it: `inventory.item.$event` (`updated`, `gone`, `deleted`,
     * `restored`) and its search document.
     *
     * @throws RuntimeException
     */
    public function saveItem(Item $item, string $event): void;

    /**
     * A purchase by id; null when there is none.
     *
     * @throws RuntimeException
     */
    public function purchase(string $id): ?Purchase;

    /**
     * Every purchase.
     *
     * @return list<Purchase>
     * @throws RuntimeException
     */
    public function purchases(): array;

    /**
     * Keeps a new purchase with its items (each linked to the matters given) in one transaction:
     * `inventory.purchase.created`, each item's `inventory.item.created` and search document.
     *
     * @param list<Item> $items
     * @param list<string> $matterIds
     * @throws RuntimeException
     */
    public function addPurchase(Purchase $purchase, array $items, array $matterIds): void;

    /**
     * Keeps a changed purchase: `inventory.purchase.updated`, and its items' search documents
     * again (they hold the shop, the seller and the order number).
     *
     * @throws RuntimeException
     */
    public function savePurchase(Purchase $purchase): void;

    /**
     * Removes a purchase for good with its file records: its items stay, without it (each
     * announced as `updated` with its search document), then `inventory.purchase.deleted`.
     *
     * @throws RuntimeException
     */
    public function deletePurchase(Purchase $purchase, DateTimeImmutable $at): void;

    /**
     * Every category, by name.
     *
     * @return list<Category>
     * @throws RuntimeException
     */
    public function categories(): array;

    /**
     * A category by id; null when there is none.
     *
     * @throws RuntimeException
     */
    public function category(string $id): ?Category;

    /**
     * Keeps a new or renamed category; its items' search documents again (they hold its name).
     *
     * @throws RuntimeException
     */
    public function saveCategory(Category $category): void;

    /**
     * Removes a category for good (one no item uses; deleted items lose it).
     *
     * @throws RuntimeException
     */
    public function deleteCategory(Category $category): void;

    /**
     * The entries of several items, oldest first, by item id (removed ones left out).
     *
     * @param list<string> $itemIds
     * @return array<string, list<Entry>>
     * @throws RuntimeException
     */
    public function entriesOf(array $itemIds): array;

    /**
     * An entry by id (not removed), or null.
     *
     * @throws RuntimeException
     */
    public function entry(string $id): ?Entry;

    /**
     * Keeps a new entry, with its item touched (`updated`, with its search document).
     *
     * @throws RuntimeException
     */
    public function addEntry(Entry $entry, Item $touched): void;

    /**
     * Takes an entry out of its item's timeline, with its item touched.
     *
     * @throws RuntimeException
     */
    public function removeEntry(Entry $entry, Item $touched, DateTimeImmutable $at): void;

    /**
     * The files of several purchases, oldest first, by purchase id.
     *
     * @param list<string> $purchaseIds
     * @return array<string, list<PurchaseFile>>
     * @throws RuntimeException
     */
    public function purchaseFilesOf(array $purchaseIds): array;

    /**
     * A purchase's file by id, or null.
     *
     * @throws RuntimeException
     */
    public function purchaseFile(string $id): ?PurchaseFile;

    /**
     * Keeps a new file of a purchase, with the purchase touched (`inventory.purchase.updated`).
     *
     * @throws RuntimeException
     */
    public function addPurchaseFile(PurchaseFile $file, Purchase $touched): void;

    /**
     * Removes a file of a purchase, with the purchase touched.
     *
     * @throws RuntimeException
     */
    public function removePurchaseFile(PurchaseFile $file, Purchase $touched): void;

    /**
     * The matters each item is linked to, oldest link first, by item id.
     *
     * @param list<string> $itemIds
     * @return array<string, list<string>>
     * @throws RuntimeException
     */
    public function mattersOf(array $itemIds): array;

    /**
     * The ids of the items linked to a matter (deleted ones too), oldest link first.
     *
     * @return list<string>
     * @throws RuntimeException
     */
    public function itemsOfMatter(string $matterId): array;

    /**
     * Links an item to a matter (the same link twice is one), announcing the item as `updated`;
     * false when it was linked already.
     *
     * @throws RuntimeException
     */
    public function linkMatter(string $itemId, string $matterId): bool;

    /**
     * Removes a link between an item and a matter, announcing the item as `updated`; false when
     * there was none.
     *
     * @throws RuntimeException
     */
    public function unlinkMatter(string $itemId, string $matterId): bool;

    /**
     * The reminders of an item sent before (`DueReminder::key()`).
     *
     * @return list<string>
     * @throws RuntimeException
     */
    public function sentReminders(string $itemId): array;

    /**
     * Sends a reminder once: recorded as sent with its notification
     * (`inventory.notification.requested`) in one transaction; false when it was sent before.
     *
     * @throws RuntimeException
     */
    public function remind(DueReminder $reminder): bool;

    /**
     * Announces the search document of every item not deleted again, then
     * `inventory.searchReindex.completed` with the reindex id and the count (contract/search.md).
     *
     * @return int how many documents
     * @throws RuntimeException
     */
    public function reindex(string $reindexId): int;

    /**
     * Removes for good the items deleted before a moment (with their entries, links and reminders),
     * announcing each as `inventory.item.purged`.
     *
     * @return int how many
     * @throws RuntimeException
     */
    public function purge(DateTimeImmutable $deletedBefore): int;
}
