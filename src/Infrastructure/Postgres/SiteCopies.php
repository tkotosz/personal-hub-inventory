<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\Entry;
use App\Domain\Item;
use App\Domain\Kit;
use App\Domain\KitCopies;
use RuntimeException;

use function Safe\json_encode;

/**
 * The copies of the kits on the owner's site, made anew inside the transaction that changes a kit or an item: what the
 * owner takes away is gone for visitors in that moment. `PostgresKits`, `PostgresInventory` and `PostgresSiteKits` call
 * `hold()` before they write and `renew()` after it.
 */
final readonly class SiteCopies
{
    public function __construct(private Database $database)
    {
    }

    /**
     * Until the transaction ends no other change makes copies, so none is made of what another is just changing. Taken
     * before anything is written: two changes never wait for each other.
     *
     * @throws RuntimeException
     */
    public function hold(): void
    {
        $this->database->change('LOCK TABLE site_kits IN SHARE ROW EXCLUSIVE MODE');
    }

    /**
     * All copies, as each can name the others; few kits are on the site.
     *
     * @param ?string $itemId only when one of them holds this item
     * @throws RuntimeException
     */
    public function renew(?string $itemId = null): void
    {
        $slugs = $keys = [];
        foreach (
            $this->database->rows('SELECT kit, slug, picture_key FROM site_kits WHERE published_at IS NOT NULL') as $row
        ) {
            $id = Database::text($row, 'kit');
            $slugs[$id] = Database::text($row, 'slug');
            $keys[$id] = Database::text($row, 'picture_key');
        }
        $kits = $this->kits(array_keys($slugs));
        if ($itemId !== null && !array_any($kits, static fn (Kit $kit): bool => $kit->content->holds($itemId))) {
            return;
        }
        $ids = array_values(array_unique(array_merge(...array_values(array_map(
            static fn (Kit $kit): array => $kit->content->itemIds(),
            $kits,
        )))));
        $copies = new KitCopies($kits, $this->items($ids), $this->entries($ids));
        foreach ($kits as $id => $kit) {
            $copy = $copies->of($kit, $slugs, $keys[$id] ?? '');
            $this->database->change('UPDATE site_kits SET content = ?, position = ? WHERE kit = ?', [
                $copy === null ? null : json_encode($copy->content, JSON_PRESERVE_ZERO_FRACTION),
                $copy?->position,
                $id,
            ]);
            $this->keepPictures($id, $copy->pictures ?? []);
        }
    }

    /** @param array<string, string> $pictures the files' ids, by the pictures' names: all others are gone */
    private function keepPictures(string $kitId, array $pictures): void
    {
        $names = array_keys($pictures);
        $this->database->change(
            'DELETE FROM site_kit_pictures WHERE kit = ?'
            . ($names === [] ? '' : ' AND name NOT IN (' . Database::marks($names, 'text') . ')'),
            [$kitId, ...$names],
        );
        foreach ($pictures as $name => $fileId) {
            $this->database->change(
                'INSERT INTO site_kit_pictures (name, kit, file_id) VALUES (?, ?, ?) ON CONFLICT DO NOTHING',
                [$name, $kitId, $fileId],
            );
        }
    }

    /**
     * @param list<string> $ids
     * @return array<string, Kit> by name
     */
    private function kits(array $ids): array
    {
        $kits = [];
        $rows = $ids === [] ? [] : $this->database->rows(
            'SELECT name, ' . KitRows::COLUMNS . ' FROM kits WHERE id IN (' . Database::marks($ids, 'uuid')
            . ') ORDER BY name, id',
            $ids,
        );
        foreach ($rows as $row) {
            $kit = KitRows::kit($row);
            $kits[$kit->id] = $kit;
        }

        return $kits;
    }

    /**
     * @param list<string> $ids
     * @return array<string, Item>
     */
    private function items(array $ids): array
    {
        $items = [];
        $rows = $ids === [] ? [] : $this->database->rows(
            'SELECT ' . InventoryRows::ITEM_COLUMNS . ' FROM items WHERE id IN (' . Database::marks($ids, 'uuid') . ')',
            $ids,
        );
        foreach ($rows as $row) {
            $item = InventoryRows::item($row);
            $items[$item->id] = $item;
        }

        return $items;
    }

    /**
     * @param list<string> $ids
     * @return array<string, list<Entry>>
     */
    private function entries(array $ids): array
    {
        $entries = [];
        $rows = $ids === [] ? [] : $this->database->rows(
            'SELECT ' . InventoryRows::ENTRY_COLUMNS . ' FROM entries WHERE removed_at IS NULL AND item_id IN ('
            . Database::marks($ids, 'uuid') . ') ORDER BY created_at, id',
            $ids,
        );
        foreach ($rows as $row) {
            $entry = InventoryRows::entry($row);
            $entries[$entry->itemId][] = $entry;
        }

        return $entries;
    }
}
