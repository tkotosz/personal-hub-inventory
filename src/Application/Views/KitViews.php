<?php

declare(strict_types=1);

namespace App\Application\Views;

use App\Application\Shared\SlugFor;
use App\Domain\Item;
use App\Domain\Kit;
use App\Domain\KitBag;
use App\Domain\KitCopies;
use App\Domain\KitGroup;
use App\Domain\KitLine;
use App\Domain\Kits;
use App\Domain\KitSum;
use App\Domain\SiteKits;
use App\Domain\SitePage;
use RuntimeException;

/**
 * The kits as the screens and Claude read them. An item purged since is not shown, and leaves the kit
 * with its next writing; a store that is down throws.
 */
final readonly class KitViews
{
    public function __construct(
        private Kits $kits,
        private InventoryViews $inventory,
        private SiteKits $site,
        private SlugFor $slugs,
    ) {
    }

    /** @throws RuntimeException */
    public function kit(string $id): ?KitView
    {
        $kit = $this->kits->kit($id);

        return $kit === null ? null : $this->build([$kit])[0];
    }

    /**
     * Every kit by name, or those that hold an item.
     *
     * @return list<KitView>
     * @throws RuntimeException
     */
    public function kits(?string $itemId): array
    {
        return $this->build(array_values(array_filter(
            $this->kits->kits(),
            static fn (Kit $k): bool => $itemId === null || $k->content->holds($itemId),
        )));
    }

    /**
     * @param list<Kit> $kits
     * @return ($kits is non-empty-list ? non-empty-list<KitView> : list<KitView>)
     */
    private function build(array $kits): array
    {
        $ids = array_merge(...array_map(static fn (Kit $k): array => $k->content->itemIds(), $kits));
        $views = $this->inventory->itemsByIds(array_values(array_unique($ids)));
        $items = array_map(static fn (ItemView $v): Item => $v->item, $views);

        $pages = $kits === [] ? [] : $this->site->pages();
        $private = $kits === [] ? [] : $this->privateItems();

        return array_map(
            fn (Kit $kit): KitView
                => self::view($kit, $views, $items, $private, $pages[$kit->id] ?? null, $this->slugs->kit($kit)),
            $kits,
        );
    }

    /**
     * The items a line of any kit says are only for the owner. Each line says it for itself, so visitors can still read
     * of one in another line.
     *
     * @return list<string> their ids
     * @throws RuntimeException
     */
    private function privateItems(): array
    {
        $lines = array_merge(...array_map(static fn (Kit $k): array => $k->content->lines(), $this->kits->kits()));

        return array_values(array_filter(
            array_map(static fn (KitLine $l): ?string => $l->isPrivate ? $l->itemId : null, $lines),
            is_string(...),
        ));
    }

    /**
     * @param array<string, ItemView> $views
     * @param array<string, Item> $items
     * @param list<string> $private the items that are only for the owner somewhere
     */
    private static function view(
        Kit $kit,
        array $views,
        array $items,
        array $private,
        ?SitePage $site,
        string $siteSlug,
    ): KitView {
        $content = $kit->content;
        $variants = $content->variants;
        $isThere = static fn (KitLine $l): bool => $l->itemId === null || isset($items[$l->itemId]);
        $lines = array_values(array_filter($content->lines(), $isThere));
        $describes = $content->describesId === null ? null : ($views[$content->describesId] ?? null);

        return new KitView(
            $kit,
            $describes,
            $describes === null
                ? KitSum::each($lines, $items, $variants)
                : [KitSum::whole($describes->item)],
            array_map(static function (KitGroup $group) use ($views, $items, $variants, $isThere): KitGroupView {
                $own = array_values(array_filter($group->lines, $isThere));

                return new KitGroupView($group->name, KitSum::each($own, $items, $variants), array_map(
                    static fn (KitLine $l): KitLineView
                        => new KitLineView($l, $l->itemId === null ? null : $views[$l->itemId]),
                    $own,
                ));
            }, $content->groups),
            array_map(static fn (KitBag $bag): KitBagView => new KitBagView(
                $bag,
                $bag->itemId === null ? null : ($views[$bag->itemId] ?? null),
                KitSum::each(
                    array_values(array_filter($lines, static fn (KitLine $l): bool => $l->bag === $bag->name)),
                    $items,
                    $variants,
                ),
            ), $content->bags),
            $site,
            $siteSlug,
            array_map(static fn (string $id): ItemView => $views[$id], array_values(array_intersect(
                new KitCopies([], $items, [])->itemsShown($kit),
                $private,
            ))),
        );
    }
}
