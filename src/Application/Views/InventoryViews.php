<?php

declare(strict_types=1);

namespace App\Application\Views;

use App\Application\Shared\OwnerClock;
use App\Domain\Category;
use App\Domain\Day;
use App\Domain\Entry;
use App\Domain\Inventory;
use App\Domain\Item;
use App\Domain\ItemStatus;
use App\Domain\Money;
use App\Domain\Purchase;
use App\Domain\Reminders;
use App\Domain\SearchDocument;
use App\Domain\Words;
use RuntimeException;

/**
 * The inventory as the screens and Claude read it, built from the store: an item's page, a
 * purchase's page, the lists, the deadlines, the spending, the categories and the locations.
 * Everything is read and built here, which suits one person's things (a few thousand); a store
 * that is down throws.
 */
final readonly class InventoryViews
{
    public function __construct(private Inventory $inventory, private OwnerClock $clock)
    {
    }

    /** @throws RuntimeException */
    public function item(string $id): ?ItemView
    {
        $item = $this->inventory->item($id);

        return $item === null ? null : $this->build([$item])[0];
    }

    /**
     * The items of those ids, deleted ones too, by id; one that is not there is left out.
     *
     * @param list<string> $ids
     * @return array<string, ItemView>
     * @throws RuntimeException
     */
    public function itemsByIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $items = array_values(array_filter(
            [...$this->inventory->items(), ...$this->inventory->deletedItems()],
            static fn (Item $i): bool => in_array($i->id, $ids, true),
        ));
        $views = [];
        foreach ($this->build($items) as $view) {
            $views[$view->item->id] = $view;
        }

        return $views;
    }

    /**
     * A page of items that the filter takes, newest arrived first.
     *
     * @param int<1, 100> $first
     * @param int<0, max> $offset
     * @throws RuntimeException
     */
    public function items(ItemFilter $filter, int $first, int $offset): ItemPage
    {
        $items = $this->filtered($this->inventory->items(), $filter);
        usort(
            $items,
            static fn (Item $a, Item $b): int => [$b->sortDay(), $b->createdAt, $b->id]
                <=> [$a->sortDay(), $a->createdAt, $a->id],
        );

        return $this->itemPage($items, $first, $offset);
    }

    /**
     * A page of the deleted items, the latest deleted first.
     *
     * @param int<1, 100> $first
     * @param int<0, max> $offset
     * @throws RuntimeException
     */
    public function deletedItems(int $first, int $offset): ItemPage
    {
        return $this->itemPage($this->inventory->deletedItems(), $first, $offset);
    }

    /** @throws RuntimeException */
    public function purchase(string $id): ?PurchaseView
    {
        $purchase = $this->inventory->purchase($id);

        return $purchase === null ? null : $this->buildPurchases([$purchase])[0];
    }

    /**
     * A page of purchases, newest ordered first: of a shop (case and accents ignored), holding every
     * word of a query (in the shop, seller, order number and its items' names).
     *
     * @param int<1, 100> $first
     * @param int<0, max> $offset
     * @throws RuntimeException
     */
    public function purchases(?string $shop, ?string $query, int $first, int $offset): PurchasePage
    {
        $items = $this->inventory->items();
        $purchases = array_values(array_filter(
            $this->inventory->purchases(),
            static function (Purchase $p) use ($shop, $query, $items): bool {
                if ($shop !== null && trim($shop) !== '' && Words::fold($p->facts->shop) !== Words::fold($shop)) {
                    return false;
                }
                $names = array_map(
                    static fn (Item $i): string => $i->facts->title(),
                    array_filter($items, static fn (Item $i): bool => $i->purchaseId === $p->id),
                );

                return self::holds(
                    implode(' ', [$p->facts->shop, $p->facts->seller, $p->facts->orderNumber, ...$names]),
                    $query,
                );
            },
        ));
        usort(
            $purchases,
            static fn (Purchase $a, Purchase $b): int => [$b->facts->orderedOn->iso, $b->createdAt, $b->id]
                <=> [$a->facts->orderedOn->iso, $a->createdAt, $a->id],
        );
        $slice = array_slice($purchases, $offset, $first);

        return new PurchasePage(
            $slice === [] ? [] : $this->buildPurchases($slice),
            count($purchases) > $offset + $first,
            count($purchases),
        );
    }

    /**
     * Every category, by name, with how many items are in it.
     *
     * @return list<CategoryCount>
     * @throws RuntimeException
     */
    public function categories(): array
    {
        $all = [];
        $inUse = [];
        foreach ($this->inventory->items() as $item) {
            if ($item->categoryId !== null) {
                $all[$item->categoryId] = ($all[$item->categoryId] ?? 0) + 1;
                $inUse[$item->categoryId] = ($inUse[$item->categoryId] ?? 0) + ($item->isInUse() ? 1 : 0);
            }
        }

        return array_map(
            static fn (Category $c): CategoryCount => new CategoryCount($c, $all[$c->id] ?? 0, $inUse[$c->id] ?? 0),
            $this->inventory->categories(),
        );
    }

    /**
     * The locations of the items in use, the most used first (then by name); a location spelled
     * differently is one, named as most of its items spell it (then the first).
     *
     * @return list<LocationCount>
     * @throws RuntimeException
     */
    public function locations(): array
    {
        $counts = [];
        $spellings = [];
        foreach ($this->inventory->items() as $item) {
            $location = $item->facts->location;
            if (!$item->isInUse() || $location === null) {
                continue;
            }
            $key = Words::fold($location);
            $counts[$key] = ($counts[$key] ?? 0) + 1;
            $spellings[$key][] = $location;
        }
        $locations = [];
        foreach ($counts as $key => $count) {
            $locations[] = new LocationCount(self::mostUsed($spellings[$key]), $count);
        }
        usort(
            $locations,
            static fn (LocationCount $a, LocationCount $b): int
                => [$b->itemCount, Words::fold($a->name)] <=> [$a->itemCount, Words::fold($b->name)],
        );

        return $locations;
    }

    /**
     * The items in use whose warranty runs out, or whose window to send back closes, from today to
     * within the days given, the soonest first.
     *
     * @throws RuntimeException
     * @return list<ItemDeadline>
     */
    public function deadlines(int $withinDays): array
    {
        $today = $this->clock->today();
        $last = $today->plusDays($withinDays);
        $found = [];
        foreach ($this->inventory->items() as $item) {
            if (!$item->isInUse()) {
                continue;
            }
            foreach (
                [
                    [DeadlineKind::Warranty, $item->facts->warrantyUntil],
                    [DeadlineKind::Return, $item->facts->returnBy],
                ] as [$kind, $day]
            ) {
                if ($day !== null && !$day->isBefore($today) && !$day->isAfter($last)) {
                    $found[] = [$kind, $day, $item];
                }
            }
        }
        usort(
            $found,
            static fn (array $a, array $b): int => [$a[1]->iso, $a[0]->value, $a[2]->id]
                <=> [$b[1]->iso, $b[0]->value, $b[2]->id],
        );
        $unique = [];
        foreach ($found as [, , $item]) {
            $unique[$item->id] = $item;
        }
        $views = [];
        foreach ($this->build(array_values($unique)) as $view) {
            $views[$view->item->id] = $view;
        }

        return array_map(
            static fn (array $f): ItemDeadline => new ItemDeadline(
                $f[0],
                $f[1],
                $today->daysUntil($f[1]),
                $views[$f[2]->id],
            ),
            $found,
        );
    }

    /**
     * What the items cost, by category or by year, per currency: item prices (shipping stays on the
     * purchase), less refunds (a return with an amount takes that amount off, one without takes the
     * whole price off; a sale takes nothing off). Years are those the items arrived (else their
     * purchase's); `from` and `to` take the items of those days (a partial date by its first day).
     * Deleted items are left out; gone ones count.
     *
     * @return list<SpendingGroup>
     * @throws RuntimeException
     */
    public function spending(SpendingGroupBy $groupBy, ?Day $from, ?Day $to): array
    {
        $purchases = [];
        foreach ($this->inventory->purchases() as $purchase) {
            $purchases[$purchase->id] = $purchase;
        }
        $categories = [];
        foreach ($this->inventory->categories() as $category) {
            $categories[$category->id] = $category;
        }
        $groups = [];
        foreach ($this->inventory->items() as $item) {
            $day = $item->facts->acquiredOn?->firstDay()
                ?? ($item->purchaseId === null ? null : ($purchases[$item->purchaseId] ?? null)?->facts->orderedOn);
            if (($from !== null || $to !== null) && $day === null) {
                continue;
            }
            if ($day !== null && (($from !== null && $day->isBefore($from)) || ($to !== null && $day->isAfter($to)))) {
                continue;
            }
            $key = $groupBy === SpendingGroupBy::Category ? ($item->categoryId ?? '') : (string) $day?->year();
            $groups[$key] ??= ['category' => null, 'year' => null, 'totals' => [], 'count' => 0];
            $groups[$key]['count']++;
            if ($groupBy === SpendingGroupBy::Category && $item->categoryId !== null) {
                $groups[$key]['category'] = $categories[$item->categoryId] ?? null;
            }
            if ($groupBy === SpendingGroupBy::Year) {
                $groups[$key]['year'] = $day?->year();
            }
            $price = $item->facts->price;
            if ($price === null) {
                continue;
            }
            $spent = $price->minor;
            if ($item->status === ItemStatus::Returned) {
                $refund = $item->goneAmount;
                $spent -= $refund === null ? $price->minor
                    : ($refund->currency->equals($price->currency) ? $refund->minor : 0);
            }
            $code = $price->currency->code;
            $groups[$key]['totals'][$code] = [
                ($groups[$key]['totals'][$code][0] ?? 0) + $spent,
                $price->currency,
            ];
        }
        $result = [];
        foreach ($groups as $group) {
            ksort($group['totals']);
            $result[] = new SpendingGroup(
                $group['category'],
                $group['year'],
                array_values(array_map(
                    static fn (array $t): Money => Money::ofMinor($t[0], $t[1]),
                    $group['totals'],
                )),
                $group['count'],
            );
        }
        usort($result, static fn (SpendingGroup $a, SpendingGroup $b): int => $groupBy === SpendingGroupBy::Year
            ? [$a->year === null, -($a->year ?? 0)] <=> [$b->year === null, -($b->year ?? 0)]
            : [$a->category === null, Words::fold($a->category?->name->asString() ?? '')]
                <=> [$b->category === null, Words::fold($b->category?->name->asString() ?? '')]);

        return $result;
    }

    /**
     * @param list<Item> $items
     * @param int<1, 100> $first
     * @param int<0, max> $offset
     */
    private function itemPage(array $items, int $first, int $offset): ItemPage
    {
        $slice = array_slice($items, $offset, $first);

        return new ItemPage(
            $slice === [] ? [] : $this->build($slice),
            count($items) > $offset + $first,
            count($items),
        );
    }

    /**
     * @param list<Item> $items
     * @return list<Item>
     */
    private function filtered(array $items, ItemFilter $filter): array
    {
        $location = $filter->location === null || trim($filter->location) === ''
            ? null
            : Words::fold($filter->location);
        $items = array_values(array_filter($items, static fn (Item $i): bool => match ($filter->status) {
            ItemStatusFilter::InUse => !$i->status->isGone(),
            ItemStatusFilter::Gone => $i->status->isGone(),
            ItemStatusFilter::Any => true,
        } && ($filter->categoryId === null || $i->categoryId === $filter->categoryId)
            && ($location === null || Words::fold($i->facts->location ?? '') === $location)));
        if ($filter->query === null || trim($filter->query) === '') {
            return $items;
        }
        $entries = $this->inventory->entriesOf(array_map(static fn (Item $i): string => $i->id, $items));
        $categories = [];
        foreach ($this->inventory->categories() as $category) {
            $categories[$category->id] = $category;
        }
        $purchases = [];
        foreach ($this->inventory->purchases() as $purchase) {
            $purchases[$purchase->id] = $purchase;
        }
        $found = [];
        foreach ($items as $item) {
            $words = SearchDocument::of(
                $item,
                $item->categoryId === null ? null : ($categories[$item->categoryId] ?? null),
                $item->purchaseId === null ? null : ($purchases[$item->purchaseId] ?? null),
                $entries[$item->id] ?? [],
                $this->clock->zone,
            )->allWords();
            if (self::holds($words, $filter->query)) {
                $found[] = $item;
            }
        }

        return $found;
    }

    /**
     * The spelling most of them use; the first of those when several are used as often.
     *
     * @param non-empty-list<string> $spellings
     */
    private static function mostUsed(array $spellings): string
    {
        $best = $spellings[0];
        $bestCount = 0;
        foreach ($spellings as $spelling) {
            $count = count(array_keys($spellings, $spelling, true));
            if ($count > $bestCount) {
                [$best, $bestCount] = [$spelling, $count];
            }
        }

        return $best;
    }

    /** Whether the text holds every word of the query (case and accents ignored); no query: yes. */
    private static function holds(string $text, ?string $query): bool
    {
        $text = Words::fold($text);
        foreach (explode(' ', Words::fold($query ?? '')) as $word) {
            if ($word !== '' && !str_contains($text, $word)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param list<Item> $items
     * @return list<ItemView>
     */
    private function build(array $items): array
    {
        $ids = array_map(static fn (Item $i): string => $i->id, $items);
        $entries = $this->inventory->entriesOf($ids);
        $purchaseIds = array_values(array_unique(array_filter(
            array_map(static fn (Item $i): ?string => $i->purchaseId, $items),
            is_string(...),
        )));
        $files = $this->inventory->purchaseFilesOf($purchaseIds);
        $categories = [];
        foreach ($this->inventory->categories() as $category) {
            $categories[$category->id] = $category;
        }
        $now = $this->clock->now();
        $views = [];
        $purchases = [];
        foreach ($purchaseIds as $id) {
            $purchases[$id] = $this->inventory->purchase($id);
        }
        foreach ($items as $item) {
            $own = $entries[$item->id] ?? [];
            $photos = array_values(array_filter($own, static fn (Entry $e): bool => $e->isPhoto()));
            $views[] = new ItemView(
                $item,
                $item->categoryId === null ? null : ($categories[$item->categoryId] ?? null),
                $item->purchaseId === null ? null : ($purchases[$item->purchaseId] ?? null),
                array_reverse($own),
                $item->purchaseId === null ? [] : ($files[$item->purchaseId] ?? []),
                $photos[0] ?? null,
                Reminders::next($item, $now, $this->clock->zone),
                array_find($own, static fn (Entry $e): bool => $e->id === $item->officialLinkId),
                array_find($photos, static fn (Entry $e): bool => $e->id === $item->sitePhotoId),
            );
        }

        return $views;
    }

    /**
     * @param list<Purchase> $purchases
     * @return list<PurchaseView>
     */
    private function buildPurchases(array $purchases): array
    {
        $files = $this->inventory->purchaseFilesOf(array_map(static fn (Purchase $p): string => $p->id, $purchases));
        $items = $this->inventory->items();
        $views = [];
        foreach ($purchases as $purchase) {
            $own = array_values(array_filter($items, static fn (Item $i): bool => $i->purchaseId === $purchase->id));
            usort($own, static fn (Item $a, Item $b): int => [$a->createdAt, $a->id] <=> [$b->createdAt, $b->id]);
            $views[] = new PurchaseView($purchase, $files[$purchase->id] ?? [], $own === [] ? [] : $this->build($own));
        }

        return $views;
    }
}
