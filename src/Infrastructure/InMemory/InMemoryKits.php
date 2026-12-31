<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\Kit;
use App\Domain\KitDocument;
use App\Domain\Kits;
use App\Domain\Words;

/**
 * The kits in memory, beside the in-memory inventory: for the application tests. What a real store
 * announces is listed there (`announced`, `searchDocuments`, `documentLog`).
 */
final class InMemoryKits implements Kits
{
    /** @var array<string, Kit> */
    private array $kits = [];

    public function __construct(private readonly InMemoryInventory $inventory)
    {
    }

    public function kit(string $id): ?Kit
    {
        return $this->kits[$id] ?? null;
    }

    public function kits(): array
    {
        $kits = array_values($this->kits);
        usort($kits, static fn (Kit $a, Kit $b): int
            => [Words::fold($a->content->name), $a->id] <=> [Words::fold($b->content->name), $b->id]);

        return $kits;
    }

    public function add(Kit $kit): void
    {
        $this->keep($kit, 'created');
    }

    public function save(Kit $kit): bool
    {
        if (($this->kits[$kit->id] ?? null)?->version !== $kit->version - 1) {
            return false;
        }
        $this->keep($kit, 'updated');

        return true;
    }

    public function delete(Kit $kit): void
    {
        unset($this->kits[$kit->id]);
        $this->inventory->announced[] = "inventory.kit.deleted $kit->id";
        $this->document($kit->id, null);
    }

    public function resendDocuments(): int
    {
        foreach ($this->kits as $kit) {
            $this->document($kit->id, KitDocument::of($kit));
        }

        return count($this->kits);
    }

    private function keep(Kit $kit, string $event): void
    {
        $this->kits[$kit->id] = $kit;
        $this->inventory->announced[] = "inventory.kit.$event $kit->id";
        $this->document($kit->id, KitDocument::of($kit));
    }

    /** @param array<string, mixed>|null $data */
    private function document(string $id, ?array $data): void
    {
        $this->inventory->searchDocuments[$id] = $data;
        $this->inventory->documentLog[] = [$id, $data];
        $this->inventory->announced[] = 'inventory.searchDocument.' . ($data === null ? 'deleted' : 'updated') . " $id";
    }
}
