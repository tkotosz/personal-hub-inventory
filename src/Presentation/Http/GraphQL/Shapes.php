<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

use App\Application\ItemsOfMatter\Data\MatterItems;
use App\Application\ItemsOfMatter\Data\MatterItemsQuery;
use App\Application\ItemsOfMatter\ItemsOfMatter;
use App\Application\ListCategories\Data\CategoriesQuery;
use App\Application\ListCategories\ListCategories;
use App\Application\ShowPurchase\Data\PurchaseQuery;
use App\Application\ShowPurchase\ShowPurchase;
use App\Application\Views\CategoryCount;
use App\Application\Views\ItemDeadline;
use App\Application\Views\ItemPage;
use App\Application\Views\ItemView;
use App\Application\Views\PurchasePage;
use App\Application\Views\PurchaseView;
use App\Application\Views\SpendingGroup;
use App\Domain\Category;
use App\Domain\Entry;
use App\Domain\FileRef;
use App\Domain\FileRole;
use App\Domain\InvalidInput;
use App\Domain\Money;
use App\Domain\NotAllowed;
use App\Domain\NotFound;
use App\Domain\Purchase;
use App\Domain\PurchaseFile;
use DateTimeImmutable;
use DateTimeZone;
use PersonalHub\Sdk\GraphQL\Connection;
use RuntimeException;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

/**
 * The views in the GraphQL schema's shapes (`schema/admin.graphql`). What another object reaches
 * (an item's purchase with its files and items, a category's counts, a matter's items) is read
 * only when it is asked for: those are functions the default field resolver calls.
 */
final class Shapes
{
    /** @var array<string, CategoryCount>|null the categories' counts, read once per request (the kernel boots for each) */
    private ?array $counts = null;

    public function __construct(private readonly Pipelines $pipelines)
    {
    }

    /** @return array<string, mixed> */
    public function item(ItemView $view): array
    {
        $item = $view->item;
        $facts = $item->facts;
        $purchase = $view->purchase;

        return [
            'id' => $item->id,
            'name' => $facts->name->asString(),
            'brand' => $facts->brand,
            'model' => $facts->model,
            'details' => $facts->details,
            'serialNumber' => $facts->serialNumber,
            'quantity' => $facts->quantity,
            'category' => $view->category === null ? null : $this->category($view->category),
            'location' => $facts->location,
            'acquired' => $facts->acquired->value,
            'acquiredOn' => $facts->acquiredOn?->asString(),
            'price' => self::money($facts->price),
            'warrantyUntil' => $facts->warrantyUntil?->iso,
            'warrantyNote' => $facts->warrantyNote,
            'returnBy' => $facts->returnBy?->iso,
            'status' => $item->status->value,
            'goneOn' => $item->goneOn?->iso,
            'goneAmount' => self::money($item->goneAmount),
            'purchase' => $purchase === null ? null : $this->purchaseOf($purchase),
            'picture' => $view->picture === null ? null : self::entryFile($view->picture),
            'entries' => array_map(self::entry(...), $view->entries),
            'purchaseFiles' => array_map(self::purchaseFile(...), $view->purchaseFiles),
            'matterLinks' => array_map(
                fn (string $id): array => ['matterId' => $id, 'matter' => $this->matter($id)],
                $view->matterIds,
            ),
            'nextReminderAt' => $view->nextReminderAt === null ? null : self::time($view->nextReminderAt),
            'createdAt' => self::time($item->createdAt),
            'updatedAt' => self::time($item->updatedAt),
            'deletedAt' => $item->deletedAt === null ? null : self::time($item->deletedAt),
        ];
    }

    /** @return array<string, mixed> */
    public function purchase(PurchaseView $view): array
    {
        return [
            ...self::purchaseFields($view->purchase),
            'files' => array_map(self::purchaseFile(...), $view->files),
            'items' => array_map($this->item(...), $view->items),
        ];
    }

    /**
     * A matter as inventory knows it: its id, and its items read when asked for.
     *
     * @return array<string, mixed>
     */
    public function matter(string $id): array
    {
        return [
            'id' => $id,
            'inventoryItems' => function () use ($id): array {
                $items = $this->pipelines->run(ItemsOfMatter::class, new MatterItemsQuery($id));
                if ($items instanceof BrokenPipe) {
                    throw new RuntimeException("The matter's items could not be read", 0, $items->exception);
                }

                return array_map($this->item(...), $items->items);
            },
        ];
    }

    /** @return array<string, mixed> */
    public function category(Category $category): array
    {
        return [
            'id' => $category->id,
            'name' => $category->name->asString(),
            'itemCount' => fn (): int => $this->counts()[$category->id]->itemCount ?? 0,
            'inUseCount' => fn (): int => $this->counts()[$category->id]->inUseCount ?? 0,
        ];
    }

    /** @return array<string, mixed> */
    public function categoryCount(CategoryCount $count): array
    {
        return [
            ...$this->category($count->category),
            'itemCount' => $count->itemCount,
            'inUseCount' => $count->inUseCount,
        ];
    }

    /** @return array<string, mixed> */
    public function deadline(ItemDeadline $deadline): array
    {
        return [
            'kind' => $deadline->kind->value,
            'date' => $deadline->date->iso,
            'daysLeft' => $deadline->daysLeft,
            'item' => $this->item($deadline->item),
        ];
    }

    /** @return array<string, mixed> */
    public function spending(SpendingGroup $group): array
    {
        return [
            'category' => $group->category === null ? null : $this->category($group->category),
            'year' => $group->year,
            'totals' => array_map(static fn (Money $m): ?array => self::money($m), $group->totals),
            'itemCount' => $group->itemCount,
        ];
    }

    /** @return array<string, mixed> an ItemConnection; the cursor is the offset of the next page */
    public function itemPage(ItemPage $page, int $offset): array
    {
        return self::connection(
            array_map($this->item(...), $page->items),
            $page->hasNextPage,
            $page->totalCount,
            $offset,
        );
    }

    /** @return array<string, mixed> a PurchaseConnection */
    public function purchasePage(PurchasePage $page, int $offset): array
    {
        return self::connection(
            array_map($this->purchase(...), $page->purchases),
            $page->hasNextPage,
            $page->totalCount,
            $offset,
        );
    }

    /** @return array<string, mixed> */
    public static function entry(Entry $entry): array
    {
        return [
            'id' => $entry->id,
            'kind' => $entry->kind->value,
            'createdAt' => self::time($entry->createdAt),
            'text' => $entry->text,
            'url' => $entry->url,
            'title' => $entry->title,
            'file' => self::entryFile($entry),
        ];
    }

    /** @return array<string, mixed> */
    public static function purchaseFile(PurchaseFile $file): array
    {
        return self::file($file->id, $file->file, $file->role, $file->createdAt);
    }

    /** @return array{amount: string, currency: string}|null */
    public static function money(?Money $money): ?array
    {
        return $money === null ? null : ['amount' => $money->decimal(), 'currency' => $money->currency->code];
    }

    /** @return list<array{path: list<string>, code: string, message: string}> */
    public static function userErrors(InvalidInput|NotFound|NotAllowed $error): array
    {
        return [match (true) {
            $error instanceof InvalidInput => [
                'path' => $error->path,
                'code' => $error->code,
                'message' => $error->message,
            ],
            $error instanceof NotFound => ['path' => ['id'], 'code' => 'NOT_FOUND', 'message' => $error->message],
            $error instanceof NotAllowed => ['path' => [], 'code' => $error->code, 'message' => $error->message],
        }];
    }

    public static function time(DateTimeImmutable $time): string
    {
        return $time->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z');
    }

    /**
     * An item's purchase: its own fields now, its files and items when asked for.
     *
     * @return array<string, mixed>
     */
    private function purchaseOf(Purchase $purchase): array
    {
        $view = null;
        $load = function () use ($purchase, &$view): ?PurchaseView {
            if ($view === null) {
                $found = $this->pipelines->run(ShowPurchase::class, new PurchaseQuery($purchase->id));
                if ($found instanceof BrokenPipe) {
                    throw new RuntimeException('The purchase could not be read', 0, $found->exception);
                }
                $view = $found instanceof PurchaseView ? $found : null;
            }

            return $view;
        };

        return [
            ...self::purchaseFields($purchase),
            'files' => static fn (): array => array_map(self::purchaseFile(...), $load()->files ?? []),
            'items' => fn (): array => array_map($this->item(...), $load()->items ?? []),
        ];
    }

    /** @return array<string, CategoryCount> */
    private function counts(): array
    {
        if ($this->counts === null) {
            $categories = $this->pipelines->run(ListCategories::class, new CategoriesQuery());
            if ($categories instanceof BrokenPipe) {
                throw new RuntimeException('The categories could not be read', 0, $categories->exception);
            }
            $this->counts = [];
            foreach ($categories->categories as $count) {
                $this->counts[$count->category->id] = $count;
            }
        }

        return $this->counts;
    }

    /** @return array<string, mixed> */
    private static function purchaseFields(Purchase $purchase): array
    {
        $facts = $purchase->facts;

        return [
            'id' => $purchase->id,
            'shop' => $facts->shop,
            'seller' => $facts->seller,
            'orderNumber' => $facts->orderNumber,
            'orderedOn' => $facts->orderedOn->iso,
            'total' => self::money($facts->total),
            'orderLink' => $facts->orderLink,
            'createdAt' => self::time($purchase->createdAt),
            'updatedAt' => self::time($purchase->updatedAt),
        ];
    }

    /** @return array<string, mixed>|null */
    private static function entryFile(Entry $entry): ?array
    {
        return $entry->file === null
            ? null
            : self::file($entry->id, $entry->file, $entry->role ?? FileRole::Other, $entry->createdAt);
    }

    /** @return array<string, mixed> */
    private static function file(string $id, FileRef $file, FileRole $role, DateTimeImmutable $at): array
    {
        return [
            'id' => $id,
            'fileId' => $file->fileId,
            'path' => $file->path,
            'name' => $file->name,
            'mediaType' => $file->mediaType,
            'size' => $file->size,
            'role' => $role->value,
            'createdAt' => self::time($at),
        ];
    }

    /**
     * @param list<array<string, mixed>> $nodes
     * @return array<string, mixed>
     */
    private static function connection(array $nodes, bool $hasNextPage, int $totalCount, int $offset): array
    {
        return [
            'nodes' => $nodes,
            'pageInfo' => [
                'hasNextPage' => $hasNextPage,
                'endCursor' => $hasNextPage ? Connection::encodeCursor((string) ($offset + count($nodes))) : null,
            ],
            'totalCount' => $totalCount,
        ];
    }
}
