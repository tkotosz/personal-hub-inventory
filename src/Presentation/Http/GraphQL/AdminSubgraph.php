<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

use App\Application\AddItemEntry\AddItemEntry;
use App\Application\AddItemEntry\Data\AddedEntry;
use App\Application\AddItemEntry\Data\NewEntry;
use App\Application\AddPurchaseFile\AddPurchaseFile;
use App\Application\AddPurchaseFile\Data\AddedPurchaseFile;
use App\Application\AddPurchaseFile\Data\NewPurchaseFile;
use App\Application\ChooseSitePhoto\ChooseSitePhoto;
use App\Application\ChooseSitePhoto\Data\SitePhotoChoice;
use App\Application\CreateCategory\CreateCategory;
use App\Application\CreateCategory\Data\NewCategory;
use App\Application\CreateItem\CreateItem;
use App\Application\CreateItem\Data\NewItem;
use App\Application\CreatePurchase\CreatePurchase;
use App\Application\CreatePurchase\Data\NewPurchase;
use App\Application\DeleteCategory\Data\CategoryDeletion;
use App\Application\DeleteCategory\DeleteCategory;
use App\Application\DeleteItem\Data\ItemDeletion;
use App\Application\DeleteItem\DeleteItem;
use App\Application\DeletePurchase\Data\PurchaseDeletion;
use App\Application\DeletePurchase\DeletePurchase;
use App\Application\ListCategories\Data\CategoriesQuery;
use App\Application\ListCategories\ListCategories;
use App\Application\ListItems\Data\ItemsQuery;
use App\Application\ListItems\ListItems;
use App\Application\ListLocations\Data\LocationsQuery;
use App\Application\ListLocations\ListLocations;
use App\Application\ListPurchases\Data\PurchasesQuery;
use App\Application\ListPurchases\ListPurchases;
use App\Application\MarkItemGone\Data\Going;
use App\Application\MarkItemGone\MarkItemGone;
use App\Application\MarkItemInUse\Data\BackInUse;
use App\Application\MarkItemInUse\MarkItemInUse;
use App\Application\RemoveItemEntry\Data\EntryRemoval;
use App\Application\RemoveItemEntry\Data\RemovedEntry;
use App\Application\RemoveItemEntry\RemoveItemEntry;
use App\Application\RemovePurchaseFile\Data\PurchaseFileRemoval;
use App\Application\RemovePurchaseFile\RemovePurchaseFile;
use App\Application\RenameCategory\Data\CategoryRename;
use App\Application\RenameCategory\RenameCategory;
use App\Application\RestoreItem\Data\ItemRestoration;
use App\Application\RestoreItem\RestoreItem;
use App\Application\ShowDeadlines\Data\DeadlinesQuery;
use App\Application\ShowDeadlines\ShowDeadlines;
use App\Application\ShowItem\Data\ItemQuery;
use App\Application\ShowItem\ShowItem;
use App\Application\ShowPurchase\Data\PurchaseQuery;
use App\Application\ShowPurchase\ShowPurchase;
use App\Application\ShowSpending\Data\SpendingQuery;
use App\Application\ShowSpending\ShowSpending;
use App\Application\UpdateItem\Data\ItemChange;
use App\Application\UpdateItem\UpdateItem;
use App\Application\UpdatePurchase\Data\PurchaseChange;
use App\Application\UpdatePurchase\UpdatePurchase;
use App\Application\Views\ItemFilter;
use App\Application\Views\ItemStatusFilter;
use App\Application\Views\ItemView;
use App\Application\Views\LocationCount;
use App\Application\Views\PurchaseView;
use App\Domain\Category;
use App\Domain\InvalidInput;
use App\Domain\Item;
use App\Domain\NotAllowed;
use App\Domain\NotFound;
use App\Domain\Purchase;
use GraphQL\Error\UserError;
use RuntimeException;
use Tkotosz\GraphQLFederation\Subgraph;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

use function Safe\file_get_contents;

/**
 * The admin GraphQL subgraph (`schema/admin.graphql`, a Federation v2 subgraph): each field that
 * needs one resolved by running a use case. Expected problems come back as `userErrors`; a store
 * that is down (a `BrokenPipe`) is a GraphQL error, as the conventions say.
 */
final class AdminSubgraph
{
    private ?Subgraph $subgraph = null;

    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly Shapes $shapes,
        private readonly OrderFields $orders,
        private readonly KitResolvers $kits,
    ) {
    }

    public function subgraph(): Subgraph
    {
        return $this->subgraph ??= new Subgraph(
            sdl: file_get_contents(dirname(__DIR__, 4) . '/schema/admin.graphql'),
            resolvers: [
                'Query.item' => fn (mixed $r, array $a): ?array => $this->item(self::id($a)),
                'Query.items' => fn (mixed $r, array $a): array => $this->items($a, false),
                'Query.deletedItems' => fn (mixed $r, array $a): array => $this->items($a, true),
                'Query.purchase' => fn (mixed $r, array $a): ?array => $this->purchase(self::id($a)),
                'Query.purchases' => fn (mixed $r, array $a): array => $this->purchases($a),
                'Query.itemCategories' => fn (): array => $this->categories(),
                'Query.itemLocations' => fn (): array => $this->locations(),
                'Query.warrantiesEnding' => fn (mixed $r, array $a): array => $this->deadlines($a),
                'Query.itemSpending' => fn (mixed $r, array $a): array => $this->spending($a),
                'Query.pendingOrders' => fn (): array => $this->orders->pending(),
                'Query.inventoryOrder' => fn (mixed $r, array $a): ?array => $this->orders->order(self::id($a)),
                'Query.closedOrders' => fn (mixed $r, array $a): array => $this->orders->closed($a),
                'Query.inventoryKits' => fn (): array => $this->kits->kits(),
                'Query.inventoryKit' => fn (mixed $r, array $a): ?array => $this->kits->kit(self::id($a)),
                'Item.kits' => fn (array $item): array => $this->kits->kits(self::key($item)),
                'Mutation.saveKit' => fn (mixed $r, array $a): array => $this->kits->save($a),
                'Mutation.addToKit' => fn (mixed $r, array $a): array => $this->kits->add($a),
                'Mutation.setKitPhotos' => fn (mixed $r, array $a): array => $this->kits->setPhotos($a),
                'Mutation.showKitOnSite' => fn (mixed $r, array $a): array => $this->kits->showOnSite($a),
                'Mutation.takeKitOffSite' => fn (mixed $r, array $a): array => $this->kits->takeOffSite(self::id($a)),
                'Mutation.deleteKit' => fn (mixed $r, array $a): array => $this->kits->delete(self::id($a)),
                'Mutation.readOrderMail' => fn (mixed $r, array $a): array => $this->orders->readMail($a),
                'Mutation.addOrder' => fn (mixed $r, array $a): array => $this->orders->add($a),
                'Mutation.updateOrder' => fn (mixed $r, array $a): array => $this->orders->update($a),
                'Mutation.markOrderArrived' => fn (mixed $r, array $a): array => $this->orders->arrived($a),
                'Mutation.putAwayOrder' => fn (mixed $r, array $a): array => $this->orders->putAway($a),
                'Mutation.closeOrder' => fn (mixed $r, array $a): array => $this->orders->close($a),
                'Mutation.reopenOrder' => fn (mixed $r, array $a): array => $this->orders->reopen($a),
                'Mutation.mergeOrder' => fn (mixed $r, array $a): array => $this->orders->merge($a),
                'Mutation.createPurchase' => fn (mixed $r, array $a): array => $this->createPurchase($a),
                'Mutation.updatePurchase' => fn (mixed $r, array $a): array => $this->updatePurchase($a),
                'Mutation.addPurchaseFile' => fn (mixed $r, array $a): array => $this->addPurchaseFile($a),
                'Mutation.removePurchaseFile' => fn (mixed $r, array $a): array => $this->purchasePayload(
                    $this->pipelines->run(RemovePurchaseFile::class, new PurchaseFileRemoval(self::id($a))),
                ),
                'Mutation.deletePurchase' => fn (mixed $r, array $a): array => $this->purchasePayload(
                    $this->pipelines->run(DeletePurchase::class, new PurchaseDeletion(self::id($a))),
                    deleted: true,
                ),
                'Mutation.createItem' => fn (mixed $r, array $a): array => $this->createItem($a),
                'Mutation.updateItem' => fn (mixed $r, array $a): array => $this->updateItem($a),
                'Mutation.markItemGone' => fn (mixed $r, array $a): array => $this->markGone($a),
                'Mutation.markItemInUse' => fn (mixed $r, array $a): array => $this->itemPayload(
                    $this->pipelines->run(MarkItemInUse::class, new BackInUse(self::id($a))),
                ),
                'Mutation.addItemNote' => fn (mixed $r, array $a): array => $this->addEntry('NOTE', $a),
                'Mutation.addItemLink' => fn (mixed $r, array $a): array => $this->addEntry('LINK', $a),
                'Mutation.addItemFile' => fn (mixed $r, array $a): array => $this->addEntry('FILE', $a),
                'Mutation.removeItemEntry' => fn (mixed $r, array $a): array => $this->removeEntry($a),
                'Mutation.chooseSitePhoto' => fn (mixed $r, array $a): array => $this->itemPayload(
                    $this->pipelines->run(ChooseSitePhoto::class, new SitePhotoChoice(
                        Arguments::string($a, 'itemId') ?? '',
                        Arguments::string($a, 'entryId'),
                    )),
                ),
                'Mutation.createItemCategory' => fn (mixed $r, array $a): array => $this->categoryPayload(
                    $this->pipelines->run(CreateCategory::class, new NewCategory(
                        Arguments::string(Arguments::input($a), 'name') ?? '',
                    )),
                ),
                'Mutation.renameItemCategory' => fn (mixed $r, array $a): array => $this->categoryPayload(
                    $this->pipelines->run(RenameCategory::class, new CategoryRename(
                        self::id($a),
                        Arguments::string(Arguments::input($a), 'name') ?? '',
                    )),
                ),
                'Mutation.deleteItemCategory' => fn (mixed $r, array $a): array => $this->categoryPayload(
                    $this->pipelines->run(DeleteCategory::class, new CategoryDeletion(self::id($a))),
                ),
                'Mutation.deleteItem' => fn (mixed $r, array $a): array => $this->itemPayload(
                    $this->pipelines->run(DeleteItem::class, new ItemDeletion(self::id($a))),
                ),
                'Mutation.restoreItem' => fn (mixed $r, array $a): array => $this->itemPayload(
                    $this->pipelines->run(RestoreItem::class, new ItemRestoration(self::id($a))),
                ),
            ],
            references: [
                'Item' => fn (array $representation): ?array => $this->item(self::key($representation)),
                'Purchase' => fn (array $representation): ?array => $this->purchase(self::key($representation)),
                'InventoryKit' => fn (array $representation): ?array => $this->kits->kit(self::key($representation)),
                'InventoryOrder' => fn (array $representation): ?array => $this->orders->order(
                    self::key($representation),
                ),
            ],
        );
    }

    /** @return array<string, mixed>|null */
    private function item(string $id): ?array
    {
        $view = $this->pipelines->run(ShowItem::class, new ItemQuery($id));

        return match (true) {
            $view instanceof ItemView => $this->shapes->item($view),
            $view instanceof NotFound => null,
            $view instanceof BrokenPipe => throw new RuntimeException(
                'The item could not be read',
                0,
                $view->exception,
            ),
        };
    }

    /** @return array<string, mixed>|null */
    private function purchase(string $id): ?array
    {
        $view = $this->pipelines->run(ShowPurchase::class, new PurchaseQuery($id));

        return match (true) {
            $view instanceof PurchaseView => $this->shapes->purchase($view),
            $view instanceof NotFound => null,
            $view instanceof BrokenPipe => throw new RuntimeException(
                'The purchase could not be read',
                0,
                $view->exception,
            ),
        };
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function items(array $args, bool $deleted): array
    {
        [$first, $offset] = Arguments::paging($args);
        $filter = Arguments::input($args, 'filter');
        $page = $this->pipelines->run(ListItems::class, new ItemsQuery(
            new ItemFilter(
                Arguments::string($filter, 'categoryId'),
                ItemStatusFilter::tryFrom(Arguments::string($filter, 'status') ?? '') ?? ItemStatusFilter::InUse,
                Arguments::string($filter, 'location'),
                Arguments::string($filter, 'query'),
            ),
            $first,
            $offset,
            $deleted,
        ));
        if ($page instanceof BrokenPipe) {
            throw new RuntimeException('The items could not be read', 0, $page->exception);
        }

        return $this->shapes->itemPage($page, $offset);
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function purchases(array $args): array
    {
        [$first, $offset] = Arguments::paging($args);
        $filter = Arguments::input($args, 'filter');
        $page = $this->pipelines->run(ListPurchases::class, new PurchasesQuery(
            Arguments::string($filter, 'shop'),
            Arguments::string($filter, 'query'),
            $first,
            $offset,
        ));
        if ($page instanceof BrokenPipe) {
            throw new RuntimeException('The purchases could not be read', 0, $page->exception);
        }

        return $this->shapes->purchasePage($page, $offset);
    }

    /** @return list<array<string, mixed>> */
    private function categories(): array
    {
        $categories = $this->pipelines->run(ListCategories::class, new CategoriesQuery());
        if ($categories instanceof BrokenPipe) {
            throw new RuntimeException('The categories could not be read', 0, $categories->exception);
        }

        return array_map($this->shapes->categoryCount(...), $categories->categories);
    }

    /** @return list<array{name: string, itemCount: int}> */
    private function locations(): array
    {
        $locations = $this->pipelines->run(ListLocations::class, new LocationsQuery());
        if ($locations instanceof BrokenPipe) {
            throw new RuntimeException('The locations could not be read', 0, $locations->exception);
        }

        return array_map(
            static fn (LocationCount $l): array => ['name' => $l->name, 'itemCount' => $l->itemCount],
            $locations->locations,
        );
    }

    /**
     * @param array<string, mixed> $args
     * @return list<array<string, mixed>>
     */
    private function deadlines(array $args): array
    {
        $deadlines = $this->pipelines->run(ShowDeadlines::class, new DeadlinesQuery(
            Arguments::int($args, 'withinDays') ?? 60,
        ));

        return match (true) {
            $deadlines instanceof InvalidInput => throw new UserError($deadlines->message),
            $deadlines instanceof BrokenPipe => throw new RuntimeException(
                'The deadlines could not be read',
                0,
                $deadlines->exception,
            ),
            default => array_map($this->shapes->deadline(...), $deadlines->deadlines),
        };
    }

    /**
     * @param array<string, mixed> $args
     * @return list<array<string, mixed>>
     */
    private function spending(array $args): array
    {
        $spending = $this->pipelines->run(ShowSpending::class, new SpendingQuery(
            Arguments::string($args, 'groupBy') ?? '',
            Arguments::string($args, 'from'),
            Arguments::string($args, 'to'),
        ));

        return match (true) {
            $spending instanceof InvalidInput => throw new UserError($spending->message),
            $spending instanceof BrokenPipe => throw new RuntimeException(
                'The spending could not be read',
                0,
                $spending->exception,
            ),
            default => array_map($this->shapes->spending(...), $spending->groups),
        };
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function createPurchase(array $args): array
    {
        $input = Arguments::input($args);

        return $this->purchasePayload($this->pipelines->run(CreatePurchase::class, new NewPurchase(
            Arguments::purchase($input),
            Arguments::items($input),
        )));
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function updatePurchase(array $args): array
    {
        $input = Arguments::input($args);

        return $this->purchasePayload($this->pipelines->run(UpdatePurchase::class, new PurchaseChange(
            self::id($args),
            Arguments::purchase($input),
            Arguments::given($input),
        )));
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function addPurchaseFile(array $args): array
    {
        $input = Arguments::input($args);
        $added = $this->pipelines->run(AddPurchaseFile::class, new NewPurchaseFile(
            Arguments::string($input, 'purchaseId') ?? '',
            Arguments::string($input, 'fileId'),
            Arguments::string($input, 'path'),
            Arguments::string($input, 'name'),
            Arguments::string($input, 'mediaType'),
            Arguments::int($input, 'size'),
            Arguments::string($input, 'role'),
        ));

        return match (true) {
            $added instanceof AddedPurchaseFile => [
                'file' => Shapes::purchaseFile($added->file),
                'purchase' => $this->purchase($added->purchase->id),
                'userErrors' => [],
            ],
            $added instanceof BrokenPipe => throw new RuntimeException(
                'The file could not be saved',
                0,
                $added->exception,
            ),
            default => ['file' => null, 'purchase' => null, 'userErrors' => Shapes::userErrors($added)],
        };
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function createItem(array $args): array
    {
        $input = Arguments::input($args);

        return $this->itemPayload($this->pipelines->run(CreateItem::class, new NewItem(
            Arguments::item($input),
            Arguments::string($input, 'purchaseId'),
            Arguments::string($input, 'officialLink'),
        )));
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function updateItem(array $args): array
    {
        $input = Arguments::input($args);

        return $this->itemPayload($this->pipelines->run(UpdateItem::class, new ItemChange(
            self::id($args),
            Arguments::item($input),
            Arguments::given($input),
            Arguments::string($input, 'purchaseId'),
            Arguments::string($input, 'officialLink'),
        )));
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function markGone(array $args): array
    {
        $input = Arguments::input($args);

        return $this->itemPayload($this->pipelines->run(MarkItemGone::class, new Going(
            Arguments::string($input, 'itemId') ?? '',
            Arguments::string($input, 'status') ?? '',
            Arguments::string($input, 'on'),
            Arguments::money($input, 'amount'),
        )));
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function addEntry(string $kind, array $args): array
    {
        $input = Arguments::input($args);
        $added = $this->pipelines->run(AddItemEntry::class, new NewEntry(
            Arguments::string($input, 'itemId') ?? '',
            $kind,
            Arguments::string($input, 'text'),
            Arguments::string($input, 'url'),
            Arguments::string($input, 'title'),
            Arguments::string($input, 'fileId'),
            Arguments::string($input, 'path'),
            Arguments::string($input, 'name'),
            Arguments::string($input, 'mediaType'),
            Arguments::int($input, 'size'),
            Arguments::string($input, 'role'),
        ));

        return match (true) {
            $added instanceof AddedEntry => [
                'entry' => Shapes::entry($added->entry),
                'item' => $this->item($added->item->id),
                'userErrors' => [],
            ],
            $added instanceof BrokenPipe => throw new RuntimeException(
                'The entry could not be saved',
                0,
                $added->exception,
            ),
            default => ['entry' => null, 'item' => null, 'userErrors' => Shapes::userErrors($added)],
        };
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function removeEntry(array $args): array
    {
        $removed = $this->pipelines->run(RemoveItemEntry::class, new EntryRemoval(self::id($args)));

        return match (true) {
            $removed instanceof RemovedEntry => [
                'removedEntryId' => $removed->entryId,
                'item' => $this->item($removed->item->id),
                'userErrors' => [],
            ],
            $removed instanceof BrokenPipe => throw new RuntimeException(
                'The entry could not be removed',
                0,
                $removed->exception,
            ),
            default => ['removedEntryId' => null, 'item' => null, 'userErrors' => Shapes::userErrors($removed)],
        };
    }

    /** @return array<string, mixed> an ItemPayload: the item's page, or the user errors */
    private function itemPayload(Item|NotFound|NotAllowed|InvalidInput|BrokenPipe $result): array
    {
        if ($result instanceof BrokenPipe) {
            throw new RuntimeException('The item could not be saved', 0, $result->exception);
        }

        return $result instanceof Item
            ? ['item' => $this->item($result->id), 'userErrors' => []]
            : ['item' => null, 'userErrors' => Shapes::userErrors($result)];
    }

    /**
     * A PurchasePayload: the purchase's page (as it was, for a deleted one), or the user errors.
     *
     * @return array<string, mixed>
     */
    private function purchasePayload(
        Purchase|NotFound|NotAllowed|InvalidInput|BrokenPipe $result,
        bool $deleted = false,
    ): array {
        if ($result instanceof BrokenPipe) {
            throw new RuntimeException('The purchase could not be saved', 0, $result->exception);
        }
        if (!$result instanceof Purchase) {
            return ['purchase' => null, 'userErrors' => Shapes::userErrors($result)];
        }

        return [
            'purchase' => $deleted
                ? $this->shapes->purchase(new PurchaseView($result, [], []))
                : $this->purchase($result->id),
            'userErrors' => [],
        ];
    }

    /** @return array<string, mixed> */
    private function categoryPayload(Category|NotFound|NotAllowed|InvalidInput|BrokenPipe $result): array
    {
        if ($result instanceof BrokenPipe) {
            throw new RuntimeException('The category could not be saved', 0, $result->exception);
        }

        return $result instanceof Category
            ? ['category' => $this->shapes->category($result), 'userErrors' => []]
            : ['category' => null, 'userErrors' => Shapes::userErrors($result)];
    }

    /** @param array<string, mixed> $args */
    private static function id(array $args): string
    {
        return Arguments::string($args, 'id') ?? '';
    }

    /** @param array<array-key, mixed> $representation */
    private static function key(array $representation): string
    {
        return is_string($representation['id'] ?? null) ? $representation['id'] : '';
    }
}
