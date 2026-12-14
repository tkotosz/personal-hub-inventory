<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\Category;
use App\Domain\DueReminder;
use App\Domain\Entry;
use App\Domain\Inventory;
use App\Domain\Item;
use App\Domain\Purchase;
use App\Domain\PurchaseFile;
use App\Domain\SearchDocument;
use Closure;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use RuntimeException;
use Throwable;
use Tkotosz\CloudEventsOutbox\EventRecorder;

use function Safe\preg_match;

/**
 * The inventory in the service's PostgreSQL database (`migrations/001-inventory.sql`). A change and
 * its events (into the outbox table, through the same connection) are saved in one transaction:
 * `inventory.item.<event>` or `inventory.purchase.<event>`, and the search documents of the items
 * whose words changed.
 */
final readonly class PostgresInventory implements Inventory
{
    private const string UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

    public function __construct(private PDO $pdo, private EventRecorder $events, private DateTimeZone $zone)
    {
    }

    public function item(string $id): ?Item
    {
        if (!self::isId($id)) {
            return null;
        }
        $rows = $this->select('SELECT ' . InventoryRows::ITEM_COLUMNS . ' FROM items WHERE id = ?', [$id]);

        return $rows === [] ? null : InventoryRows::item($rows[0]);
    }

    public function items(): array
    {
        return array_map(InventoryRows::item(...), $this->select(
            'SELECT ' . InventoryRows::ITEM_COLUMNS . ' FROM items WHERE deleted_at IS NULL ORDER BY created_at, id',
        ));
    }

    public function deletedItems(): array
    {
        return array_map(InventoryRows::item(...), $this->select(
            'SELECT ' . InventoryRows::ITEM_COLUMNS
            . ' FROM items WHERE deleted_at IS NOT NULL ORDER BY deleted_at DESC, id',
        ));
    }

    public function addItem(Item $item, array $matterIds): void
    {
        $this->transaction(function () use ($item, $matterIds): void {
            $this->insertItem($item, $matterIds);
        });
    }

    public function saveItem(Item $item, string $event): void
    {
        $this->transaction(function () use ($item, $event): void {
            $this->writeItem($item);
            $this->announceItem($item, $event);
        });
    }

    public function purchase(string $id): ?Purchase
    {
        if (!self::isId($id)) {
            return null;
        }
        $rows = $this->select('SELECT ' . InventoryRows::PURCHASE_COLUMNS . ' FROM purchases WHERE id = ?', [$id]);

        return $rows === [] ? null : InventoryRows::purchase($rows[0]);
    }

    public function purchases(): array
    {
        return array_map(InventoryRows::purchase(...), $this->select(
            'SELECT ' . InventoryRows::PURCHASE_COLUMNS . ' FROM purchases ORDER BY created_at, id',
        ));
    }

    public function addPurchase(Purchase $purchase, array $items, array $matterIds): void
    {
        $this->transaction(function () use ($purchase, $items, $matterIds): void {
            $this->writePurchase($purchase);
            $this->events->record('inventory.purchase.created', $purchase->id, ['id' => $purchase->id]);
            foreach ($items as $item) {
                $this->insertItem($item, $matterIds);
            }
        });
    }

    public function savePurchase(Purchase $purchase): void
    {
        $this->transaction(function () use ($purchase): void {
            $this->writePurchase($purchase);
            $this->events->record('inventory.purchase.updated', $purchase->id, ['id' => $purchase->id]);
            foreach ($this->itemsWhere('purchase_id = ?', [$purchase->id]) as $item) {
                $this->recordDocument($item);
            }
        });
    }

    public function deletePurchase(Purchase $purchase, DateTimeImmutable $at): void
    {
        $this->transaction(function () use ($purchase, $at): void {
            $items = $this->itemsWhere('purchase_id = ? AND deleted_at IS NULL', [$purchase->id]);
            $this->execute('DELETE FROM purchases WHERE id = ?', [$purchase->id]);
            foreach ($items as $item) {
                $changed = $item->withoutPurchase($at);
                $this->writeItem($changed);
                $this->announceItem($changed, 'updated');
            }
            $this->events->record('inventory.purchase.deleted', $purchase->id, ['id' => $purchase->id]);
        });
    }

    public function categories(): array
    {
        return array_map(
            InventoryRows::category(...),
            $this->select('SELECT id, name FROM categories ORDER BY key, id'),
        );
    }

    public function category(string $id): ?Category
    {
        if (!self::isId($id)) {
            return null;
        }
        $rows = $this->select('SELECT id, name FROM categories WHERE id = ?', [$id]);

        return $rows === [] ? null : InventoryRows::category($rows[0]);
    }

    public function saveCategory(Category $category): void
    {
        $this->transaction(function () use ($category): void {
            $this->execute(
                'INSERT INTO categories (id, name, key) VALUES (?, ?, ?) '
                . 'ON CONFLICT (id) DO UPDATE SET name = EXCLUDED.name, key = EXCLUDED.key',
                [$category->id, $category->name->asString(), $category->name->key()],
            );
            foreach ($this->itemsWhere('category_id = ? AND deleted_at IS NULL', [$category->id]) as $item) {
                $this->recordDocument($item);
            }
        });
    }

    public function deleteCategory(Category $category): void
    {
        $this->execute('DELETE FROM categories WHERE id = ?', [$category->id]);
    }

    public function entriesOf(array $itemIds): array
    {
        $byItem = [];
        foreach ($itemIds as $id) {
            $byItem[$id] = [];
        }
        $ids = array_values(array_filter($itemIds, self::isId(...)));
        if ($ids === []) {
            return $byItem;
        }
        $rows = $this->select(
            'SELECT ' . InventoryRows::ENTRY_COLUMNS . ' FROM entries WHERE removed_at IS NULL AND item_id IN ('
            . self::marks($ids) . ') ORDER BY created_at, id',
            $ids,
        );
        foreach ($rows as $row) {
            $entry = InventoryRows::entry($row);
            $byItem[$entry->itemId][] = $entry;
        }

        return $byItem;
    }

    public function entry(string $id): ?Entry
    {
        if (!self::isId($id)) {
            return null;
        }
        $rows = $this->select(
            'SELECT ' . InventoryRows::ENTRY_COLUMNS . ' FROM entries WHERE id = ? AND removed_at IS NULL',
            [$id],
        );

        return $rows === [] ? null : InventoryRows::entry($rows[0]);
    }

    public function addEntry(Entry $entry, Item $touched): void
    {
        $this->transaction(function () use ($entry, $touched): void {
            $this->execute(
                'INSERT INTO entries (id, item_id, kind, created_at, text, url, title, file_id, file_path, '
                . 'file_name, media_type, size, role) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $entry->id,
                    $entry->itemId,
                    $entry->kind->value,
                    InventoryRows::time($entry->createdAt),
                    $entry->text,
                    $entry->url,
                    $entry->title,
                    $entry->file?->fileId,
                    $entry->file?->path,
                    $entry->file?->name,
                    $entry->file?->mediaType,
                    $entry->file?->size,
                    $entry->role?->value,
                ],
            );
            $this->writeItem($touched);
            $this->announceItem($touched, 'updated');
        });
    }

    public function removeEntry(Entry $entry, Item $touched, DateTimeImmutable $at): void
    {
        $this->transaction(function () use ($entry, $touched, $at): void {
            $this->execute('UPDATE entries SET removed_at = ? WHERE id = ?', [InventoryRows::time($at), $entry->id]);
            $this->writeItem($touched);
            $this->announceItem($touched, 'updated');
        });
    }

    public function purchaseFilesOf(array $purchaseIds): array
    {
        $byPurchase = [];
        foreach ($purchaseIds as $id) {
            $byPurchase[$id] = [];
        }
        $ids = array_values(array_filter($purchaseIds, self::isId(...)));
        if ($ids === []) {
            return $byPurchase;
        }
        $rows = $this->select(
            'SELECT ' . InventoryRows::FILE_COLUMNS . ' FROM purchase_files WHERE purchase_id IN ('
            . self::marks($ids) . ') ORDER BY created_at, id',
            $ids,
        );
        foreach ($rows as $row) {
            $file = InventoryRows::purchaseFile($row);
            $byPurchase[$file->purchaseId][] = $file;
        }

        return $byPurchase;
    }

    public function purchaseFile(string $id): ?PurchaseFile
    {
        if (!self::isId($id)) {
            return null;
        }
        $rows = $this->select('SELECT ' . InventoryRows::FILE_COLUMNS . ' FROM purchase_files WHERE id = ?', [$id]);

        return $rows === [] ? null : InventoryRows::purchaseFile($rows[0]);
    }

    public function addPurchaseFile(PurchaseFile $file, Purchase $touched): void
    {
        $this->transaction(function () use ($file, $touched): void {
            $this->execute(
                'INSERT INTO purchase_files (id, purchase_id, file_id, file_path, file_name, media_type, size, role, '
                . 'created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $file->id,
                    $file->purchaseId,
                    $file->file->fileId,
                    $file->file->path,
                    $file->file->name,
                    $file->file->mediaType,
                    $file->file->size,
                    $file->role->value,
                    InventoryRows::time($file->createdAt),
                ],
            );
            $this->writePurchase($touched);
            $this->events->record('inventory.purchase.updated', $touched->id, ['id' => $touched->id]);
        });
    }

    public function removePurchaseFile(PurchaseFile $file, Purchase $touched): void
    {
        $this->transaction(function () use ($file, $touched): void {
            $this->execute('DELETE FROM purchase_files WHERE id = ?', [$file->id]);
            $this->writePurchase($touched);
            $this->events->record('inventory.purchase.updated', $touched->id, ['id' => $touched->id]);
        });
    }

    public function mattersOf(array $itemIds): array
    {
        $byItem = [];
        foreach ($itemIds as $id) {
            $byItem[$id] = [];
        }
        $ids = array_values(array_filter($itemIds, self::isId(...)));
        if ($ids === []) {
            return $byItem;
        }
        $rows = $this->select(
            'SELECT item_id, matter_id FROM item_matters WHERE item_id IN (' . self::marks($ids)
            . ') ORDER BY created_at, matter_id',
            $ids,
        );
        foreach ($rows as $row) {
            if (is_string($row['item_id'] ?? null) && is_string($row['matter_id'] ?? null)) {
                $byItem[$row['item_id']][] = $row['matter_id'];
            }
        }

        return $byItem;
    }

    public function itemsOfMatter(string $matterId): array
    {
        if (!self::isId($matterId)) {
            return [];
        }
        $ids = [];
        foreach (
            $this->select(
                'SELECT item_id FROM item_matters WHERE matter_id = ? ORDER BY created_at, item_id',
                [$matterId],
            ) as $row
        ) {
            if (is_string($row['item_id'] ?? null)) {
                $ids[] = $row['item_id'];
            }
        }

        return $ids;
    }

    public function linkMatter(string $itemId, string $matterId): bool
    {
        $linked = false;
        $this->transaction(function () use ($itemId, $matterId, &$linked): void {
            $linked = $this->link($itemId, $matterId);
            if ($linked) {
                $this->events->record('inventory.item.updated', $itemId, ['id' => $itemId]);
            }
        });

        return $linked;
    }

    public function unlinkMatter(string $itemId, string $matterId): bool
    {
        if (!self::isId($itemId) || !self::isId($matterId)) {
            return false;
        }
        $unlinked = false;
        $this->transaction(function () use ($itemId, $matterId, &$unlinked): void {
            $unlinked = $this->execute(
                'DELETE FROM item_matters WHERE item_id = ? AND matter_id = ?',
                [$itemId, $matterId],
            ) > 0;
            if ($unlinked) {
                $this->events->record('inventory.item.updated', $itemId, ['id' => $itemId]);
            }
        });

        return $unlinked;
    }

    public function sentReminders(string $itemId): array
    {
        if (!self::isId($itemId)) {
            return [];
        }
        $keys = [];
        foreach (
            $this->select(
                "SELECT kind, to_char(day, 'YYYY-MM-DD') AS day, step FROM sent_reminders WHERE item_id = ?",
                [$itemId],
            ) as $row
        ) {
            if (is_string($row['kind'] ?? null) && is_string($row['day'] ?? null) && is_string($row['step'] ?? null)) {
                $keys[] = "{$row['kind']}|{$row['day']}|{$row['step']}";
            }
        }

        return $keys;
    }

    public function remind(DueReminder $reminder): bool
    {
        $sent = false;
        $this->transaction(function () use ($reminder, &$sent): void {
            $sent = $this->execute(
                'INSERT INTO sent_reminders (item_id, kind, day, step, sent_at) VALUES (?, ?, ?, ?, now()) '
                . 'ON CONFLICT DO NOTHING',
                [$reminder->itemId, $reminder->kind->value, $reminder->day->iso, "{$reminder->daysBefore}d"],
            ) > 0;
            if ($sent) {
                $this->events->record(
                    'inventory.notification.requested',
                    $reminder->itemId,
                    $reminder->notification->data(),
                );
            }
        });

        return $sent;
    }

    public function reindex(string $reindexId): int
    {
        $count = 0;
        foreach ($this->items() as $item) {
            $this->transaction(function () use ($item): void {
                $this->recordDocument($item);
            });
            ++$count;
        }
        $this->transaction(function () use ($reindexId, $count): void {
            $this->events->record(
                'inventory.searchReindex.completed',
                $reindexId,
                ['reindexId' => $reindexId, 'count' => $count],
            );
        });

        return $count;
    }

    public function purge(DateTimeImmutable $deletedBefore): int
    {
        $rows = $this->select(
            'SELECT id FROM items WHERE deleted_at IS NOT NULL AND deleted_at < ?',
            [InventoryRows::time($deletedBefore)],
        );
        $count = 0;
        foreach ($rows as $row) {
            $id = is_string($row['id'] ?? null) ? $row['id'] : null;
            if ($id === null) {
                continue;
            }
            $this->transaction(function () use ($id): void {
                $this->execute('DELETE FROM items WHERE id = ?', [$id]);
                $this->events->record('inventory.item.purged', $id, ['id' => $id]);
            });
            ++$count;
        }

        return $count;
    }

    /** @param list<string> $matterIds */
    private function insertItem(Item $item, array $matterIds): void
    {
        $this->writeItem($item);
        foreach ($matterIds as $matterId) {
            $this->link($item->id, $matterId);
        }
        $this->announceItem($item, 'created');
    }

    private function link(string $itemId, string $matterId): bool
    {
        return $this->execute(
            'INSERT INTO item_matters (item_id, matter_id, created_at) VALUES (?, ?, clock_timestamp()) '
            . 'ON CONFLICT DO NOTHING',
            [$itemId, $matterId],
        ) > 0;
    }

    private function writeItem(Item $item): void
    {
        $this->upsert('items', InventoryRows::itemRow($item));
    }

    private function writePurchase(Purchase $purchase): void
    {
        $this->upsert('purchases', InventoryRows::purchaseRow($purchase));
    }

    /**
     * @param 'items'|'purchases' $table
     * @param array<string, string|int|null> $row
     */
    private function upsert(string $table, array $row): void
    {
        $columns = array_keys($row);
        $this->execute(
            sprintf(
                'INSERT INTO %s (%s) VALUES (%s) ON CONFLICT (id) DO UPDATE SET %s',
                $table,
                implode(', ', $columns),
                implode(', ', array_fill(0, count($columns), '?')),
                implode(', ', array_map(static fn (string $c): string => "$c = EXCLUDED.$c", array_slice($columns, 1))),
            ),
            array_values($row),
        );
    }

    /**
     * @param list<string> $values
     * @return list<Item>
     */
    private function itemsWhere(string $condition, array $values): array
    {
        return array_map(
            InventoryRows::item(...),
            $this->select('SELECT ' . InventoryRows::ITEM_COLUMNS . " FROM items WHERE $condition", $values),
        );
    }

    private function announceItem(Item $item, string $event): void
    {
        $this->events->record("inventory.item.$event", $item->id, ['id' => $item->id]);
        $this->recordDocument($item);
    }

    private function recordDocument(Item $item): void
    {
        if ($item->deletedAt !== null) {
            $this->events->record(
                'inventory.searchDocument.deleted',
                $item->id,
                ['type' => 'item', 'id' => $item->id],
            );

            return;
        }
        $document = SearchDocument::of(
            $item,
            $item->categoryId === null ? null : $this->category($item->categoryId),
            $item->purchaseId === null ? null : $this->purchase($item->purchaseId),
            $this->entriesOf([$item->id])[$item->id],
            $this->zone,
        );
        $this->events->record('inventory.searchDocument.updated', $item->id, $document->data());
    }

    private static function isId(string $id): bool
    {
        return preg_match(self::UUID, $id) === 1;
    }

    /** @param list<string> $ids */
    private static function marks(array $ids): string
    {
        return implode(', ', array_fill(0, count($ids), 'CAST(? AS uuid)'));
    }

    /** @param Closure(): void $work */
    private function transaction(Closure $work): void
    {
        $outer = !$this->pdo->inTransaction();
        try {
            if ($outer) {
                $this->pdo->beginTransaction();
            }
            $work();
            if ($outer) {
                $this->pdo->commit();
            }
        } catch (Throwable $exception) {
            if ($outer && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw new RuntimeException('The inventory could not be saved: ' . $exception->getMessage(), 0, $exception);
        }
    }

    /**
     * @param list<string|int|null> $values
     * @return list<array<array-key, mixed>>
     */
    private function select(string $sql, array $values = []): array
    {
        try {
            $statement = $this->pdo->prepare($sql);
            $statement->execute($values);
            $rows = [];
            foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
                if (is_array($row)) {
                    $rows[] = $row;
                }
            }

            return $rows;
        } catch (Throwable $exception) {
            throw new RuntimeException('The inventory could not be read: ' . $exception->getMessage(), 0, $exception);
        }
    }

    /** @param list<string|int|null> $values */
    private function execute(string $sql, array $values): int
    {
        try {
            $statement = $this->pdo->prepare($sql);
            $statement->execute($values);

            return $statement->rowCount();
        } catch (Throwable $exception) {
            throw new RuntimeException('The inventory could not be saved: ' . $exception->getMessage(), 0, $exception);
        }
    }
}
