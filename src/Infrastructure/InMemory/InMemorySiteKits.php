<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\Item;
use App\Domain\Kit;
use App\Domain\KitCopies;
use App\Domain\KitCopy;
use App\Domain\KitSlug;
use App\Domain\MadePicture;
use App\Domain\PublicKit;
use App\Domain\PublicKits;
use App\Domain\SiteKits;
use App\Domain\SitePage;
use App\Domain\SitePictures;
use App\Domain\WaitingPicture;
use DateTimeImmutable;

/**
 * The owner's site in memory, beside the in-memory kits and items: for the application tests. A copy is made each time
 * it is read, so it is always that of the last change.
 */
final class InMemorySiteKits implements SiteKits, SitePictures, PublicKits
{
    /** @var array<string, array{DateTimeImmutable, string}> since when each kit is on it, and the key of its pictures */
    private array $on = [];

    /** @var array<string, string> the address each kit has or had, by its id */
    private array $slugs = [];

    /** @var array<string, string> the kit's id by every address there ever was */
    private array $all = [];

    /** @var array<string, MadePicture> */
    private array $made = [];

    /** @var array<string, DateTimeImmutable> */
    private array $tried = [];

    private int $keys = 0;

    public function __construct(private readonly InMemoryInventory $inventory, private readonly InMemoryKits $kits)
    {
    }

    public function pages(): array
    {
        $copies = $this->copies();

        return array_map(fn (Kit $kit): SitePage => new SitePage(
            $this->slugs[$kit->id],
            $this->on[$kit->id][0],
            isset($copies[$kit->id]),
        ), $this->shown());
    }

    public function slugOf(string $kitId): ?string
    {
        return $this->slugs[$kitId] ?? null;
    }

    public function isFree(KitSlug $slug, string $kitId): bool
    {
        return ($this->all[$slug->asString()] ?? $kitId) === $kitId;
    }

    public function putOn(string $kitId, KitSlug $slug, DateTimeImmutable $at): bool
    {
        if (!$this->isFree($slug, $kitId)) {
            return false;
        }
        $this->on[$kitId] ??= [$at, 'key ' . ++$this->keys];
        $this->slugs[$kitId] = $slug->asString();
        $this->all[$slug->asString()] = $kitId;
        $this->inventory->announced[] = "inventory.kit.updated $kitId";

        return true;
    }

    public function takeOff(string $kitId): void
    {
        unset($this->on[$kitId]);
        $this->inventory->announced[] = "inventory.kit.updated $kitId";
    }

    public function renew(): void
    {
        // a copy is made each time it is read
    }

    public function all(): array
    {
        $copies = $this->copies();
        uasort($copies, static fn (KitCopy $a, KitCopy $b): int => strcmp($a->position, $b->position));

        return array_map($this->public(...), array_keys($copies), $copies);
    }

    public function at(string $slug): ?PublicKit
    {
        $kitId = $this->all[$slug] ?? '';
        $copy = $this->copies()[$kitId] ?? null;

        return $copy === null ? null : $this->public($kitId, $copy);
    }

    public function picture(string $name, string $size): ?string
    {
        $made = isset($this->files()[$name]) ? ($this->made[$name] ?? null) : null;

        return match ($size) {
            'small' => $made?->small,
            'large' => $made?->large,
            default => null,
        };
    }

    public function waiting(int $most, DateTimeImmutable $now): array
    {
        $waiting = [];
        foreach ($this->files() as $name => $fileId) {
            $tried = $this->tried[$name] ?? null;
            if (!isset($this->made[$name]) && ($tried === null || $tried->modify('+1 day') <= $now)) {
                $waiting[] = new WaitingPicture($name, $fileId);
            }
        }

        return array_slice($waiting, 0, $most);
    }

    public function keep(string $name, MadePicture $picture): void
    {
        $this->made[$name] = $picture;
    }

    public function giveUp(string $name, DateTimeImmutable $now): void
    {
        $this->tried[$name] = $now;
    }

    public function forget(string $fileId): void
    {
        foreach (array_keys($this->files(), $fileId, true) as $name) {
            unset($this->made[$name], $this->tried[$name]);
        }
    }

    private function public(string $kitId, KitCopy $copy): PublicKit
    {
        return PublicKit::of($this->slugs[$kitId], $copy->content, array_map(
            static fn (MadePicture $p): array => ['width' => $p->width, 'height' => $p->height],
            $this->made,
        ));
    }

    /** @return array<string, string> the files of the pictures in the copies, by name in their order */
    private function files(): array
    {
        $files = [];
        foreach ($this->copies() as $copy) {
            $files += $copy->pictures;
        }
        ksort($files, SORT_STRING);

        return $files;
    }

    /** @return array<string, Kit> those that are on the site, by id */
    private function shown(): array
    {
        $kits = [];
        foreach ($this->kits->kits() as $kit) {
            if (isset($this->on[$kit->id])) {
                $kits[$kit->id] = $kit;
            }
        }

        return $kits;
    }

    /** @return array<string, KitCopy> those with something to show, by the kit's id */
    private function copies(): array
    {
        $kits = $this->shown();
        $items = [];
        foreach ($kits as $kit) {
            foreach ($kit->content->itemIds() as $id) {
                $items[$id] = $this->inventory->item($id);
            }
        }
        $items = array_filter($items, static fn (?Item $item): bool => $item !== null);
        $copies = new KitCopies($kits, $items, $this->inventory->entriesOf(array_keys($items)));

        return array_filter(
            array_map(fn (Kit $kit): ?KitCopy => $copies->of($kit, $this->slugs, $this->on[$kit->id][1]), $kits),
            static fn (?KitCopy $copy): bool => $copy !== null,
        );
    }
}
