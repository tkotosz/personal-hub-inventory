<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\Acquisition;
use App\Domain\Category;
use App\Domain\CategoryName;
use App\Domain\Currency;
use App\Domain\Day;
use App\Domain\Entry;
use App\Domain\EntryKind;
use App\Domain\FileRef;
use App\Domain\FileRole;
use App\Domain\Item;
use App\Domain\ItemFacts;
use App\Domain\ItemName;
use App\Domain\ItemStatus;
use App\Domain\Money;
use App\Domain\PartialDate;
use App\Domain\Purchase;
use App\Domain\PurchaseFacts;
use App\Domain\PurchaseFile;
use App\Domain\Weight;
use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;

/**
 * Items, purchases, categories, entries and purchase files to the tables' rows and back: times
 * written as UTC with microseconds and read back through to_char() (the `…_COLUMNS` constants name
 * the columns), days as `YYYY-MM-DD`, amounts as minor units and a currency. A row that holds no
 * valid value throws.
 */
final readonly class InventoryRows
{
    /** how a time is written: UTC, microseconds */
    public const string TIME = 'Y-m-d H:i:s.uP';

    private const string TEXT = "'YYYY-MM-DD\"T\"HH24:MI:SS.US\"Z\"'";
    private const string READ = 'Y-m-d\TH:i:s.u\Z';

    public const string ITEM_COLUMNS = 'id, name, brand, model, details, serial_number, quantity, category_id, '
        . 'location, acquired, acquired_on, purchase_id, price_minor, price_currency, '
        . "to_char(warranty_until, 'YYYY-MM-DD') AS warranty_until, warranty_note, "
        . "to_char(return_by, 'YYYY-MM-DD') AS return_by, status, to_char(gone_on, 'YYYY-MM-DD') AS gone_on, "
        . 'gone_minor, gone_currency, weight_grams, weight_from, about, official_link_id, site_photo_id, '
        . "to_char(created_at AT TIME ZONE 'UTC', " . self::TEXT . ') AS created_at, '
        . "to_char(updated_at AT TIME ZONE 'UTC', " . self::TEXT . ') AS updated_at, '
        . "to_char(deleted_at AT TIME ZONE 'UTC', " . self::TEXT . ') AS deleted_at';

    public const string PURCHASE_COLUMNS = 'id, shop, seller, order_number, '
        . "to_char(ordered_on, 'YYYY-MM-DD') AS ordered_on, total_minor, total_currency, order_link, "
        . "to_char(created_at AT TIME ZONE 'UTC', " . self::TEXT . ') AS created_at, '
        . "to_char(updated_at AT TIME ZONE 'UTC', " . self::TEXT . ') AS updated_at';

    public const string ENTRY_COLUMNS = 'id, item_id, kind, '
        . "to_char(created_at AT TIME ZONE 'UTC', " . self::TEXT . ') AS created_at, '
        . 'text, url, title, file_id, file_path, file_name, media_type, size, role';

    public const string FILE_COLUMNS = 'id, purchase_id, file_id, file_path, file_name, media_type, size, role, '
        . "to_char(created_at AT TIME ZONE 'UTC', " . self::TEXT . ') AS created_at';

    /** @return array<string, string|int|null> the item's columns' values, by name */
    public static function itemRow(Item $item): array
    {
        $facts = $item->facts;

        return [
            'id' => $item->id,
            'name' => $facts->name->asString(),
            'brand' => $facts->brand,
            'model' => $facts->model,
            'details' => $facts->details,
            'serial_number' => $facts->serialNumber,
            'quantity' => $facts->quantity,
            'category_id' => $item->categoryId,
            'location' => $facts->location,
            'acquired' => $facts->acquired->value,
            'acquired_on' => $facts->acquiredOn?->asString(),
            'purchase_id' => $item->purchaseId,
            'price_minor' => $facts->price?->minor,
            'price_currency' => $facts->price?->currency->code,
            'warranty_until' => $facts->warrantyUntil?->iso,
            'warranty_note' => $facts->warrantyNote,
            'return_by' => $facts->returnBy?->iso,
            'status' => $item->status->value,
            'gone_on' => $item->goneOn?->iso,
            'gone_minor' => $item->goneAmount?->minor,
            'gone_currency' => $item->goneAmount?->currency->code,
            'weight_grams' => $facts->weight?->grams,
            'weight_from' => $facts->weight?->from->value,
            'about' => $facts->about,
            'official_link_id' => $item->officialLinkId,
            'site_photo_id' => $item->sitePhotoId,
            'created_at' => self::time($item->createdAt),
            'updated_at' => self::time($item->updatedAt),
            'deleted_at' => $item->deletedAt === null ? null : self::time($item->deletedAt),
        ];
    }

    /**
     * @param array<array-key, mixed> $row
     * @throws RuntimeException a row that is no item
     */
    public static function item(array $row): Item
    {
        $name = ItemName::from(self::string($row, 'name'));
        $acquired = Acquisition::tryFrom(self::string($row, 'acquired'));
        $status = ItemStatus::tryFrom(self::string($row, 'status'));
        $acquiredOn = self::nullableString($row, 'acquired_on');
        $partial = $acquiredOn === null ? null : PartialDate::from($acquiredOn);
        $badDate = $acquiredOn !== null && $partial === null;
        if (!$name instanceof ItemName || $acquired === null || $status === null || $badDate) {
            throw new RuntimeException('A stored item is not an item');
        }
        $facts = ItemFacts::from(
            $name,
            self::nullableString($row, 'brand'),
            self::nullableString($row, 'model'),
            self::nullableString($row, 'details'),
            self::nullableString($row, 'serial_number'),
            self::int($row, 'quantity') ?? 0,
            self::nullableString($row, 'location'),
            $acquired,
            $partial,
            self::money($row, 'price'),
            self::day($row, 'warranty_until'),
            self::nullableString($row, 'warranty_note'),
            self::day($row, 'return_by'),
            self::weight($row),
            self::nullableString($row, 'about'),
        );
        if (!$facts instanceof ItemFacts) {
            throw new RuntimeException('A stored item is not an item');
        }

        return new Item(
            self::string($row, 'id'),
            $facts,
            self::nullableString($row, 'category_id'),
            self::nullableString($row, 'purchase_id'),
            $status,
            self::day($row, 'gone_on'),
            self::money($row, 'gone'),
            self::moment($row, 'created_at') ?? throw new RuntimeException('A stored item has no time'),
            self::moment($row, 'updated_at') ?? throw new RuntimeException('A stored item has no time'),
            self::moment($row, 'deleted_at'),
            self::nullableString($row, 'official_link_id'),
            self::nullableString($row, 'site_photo_id'),
        );
    }

    /** @return array<string, string|int|null> the purchase's columns' values, by name */
    public static function purchaseRow(Purchase $purchase): array
    {
        $facts = $purchase->facts;

        return [
            'id' => $purchase->id,
            'shop' => $facts->shop,
            'seller' => $facts->seller,
            'order_number' => $facts->orderNumber,
            'ordered_on' => $facts->orderedOn->iso,
            'total_minor' => $facts->total?->minor,
            'total_currency' => $facts->total?->currency->code,
            'order_link' => $facts->orderLink,
            'created_at' => self::time($purchase->createdAt),
            'updated_at' => self::time($purchase->updatedAt),
        ];
    }

    /**
     * @param array<array-key, mixed> $row
     * @throws RuntimeException a row that is no purchase
     */
    public static function purchase(array $row): Purchase
    {
        return new Purchase(
            self::string($row, 'id'),
            new PurchaseFacts(
                self::string($row, 'shop'),
                self::nullableString($row, 'seller'),
                self::nullableString($row, 'order_number'),
                self::day($row, 'ordered_on') ?? throw new RuntimeException('A stored purchase has no day'),
                self::money($row, 'total'),
                self::nullableString($row, 'order_link'),
            ),
            self::moment($row, 'created_at') ?? throw new RuntimeException('A stored purchase has no time'),
            self::moment($row, 'updated_at') ?? throw new RuntimeException('A stored purchase has no time'),
        );
    }

    /**
     * @param array<array-key, mixed> $row
     * @throws RuntimeException a row that is no category
     */
    public static function category(array $row): Category
    {
        $name = CategoryName::from(self::string($row, 'name'));
        if (!$name instanceof CategoryName) {
            throw new RuntimeException('A stored category is not a category');
        }

        return new Category(self::string($row, 'id'), $name);
    }

    /**
     * @param array<array-key, mixed> $row
     * @throws RuntimeException a row that is no entry
     */
    public static function entry(array $row): Entry
    {
        $kind = EntryKind::tryFrom(self::string($row, 'kind'));
        $role = self::nullableString($row, 'role');
        if ($kind === null || ($role !== null && FileRole::tryFrom($role) === null)) {
            throw new RuntimeException('A stored entry is not an entry');
        }

        return Entry::restore(
            self::string($row, 'id'),
            self::string($row, 'item_id'),
            $kind,
            self::moment($row, 'created_at') ?? throw new RuntimeException('A stored entry has no time'),
            self::nullableString($row, 'text'),
            self::nullableString($row, 'url'),
            self::nullableString($row, 'title'),
            self::file($row),
            $role === null ? null : FileRole::tryFrom($role),
        );
    }

    /**
     * @param array<array-key, mixed> $row
     * @throws RuntimeException a row that is no file of a purchase
     */
    public static function purchaseFile(array $row): PurchaseFile
    {
        $role = FileRole::tryFrom(self::string($row, 'role'));

        return new PurchaseFile(
            self::string($row, 'id'),
            self::string($row, 'purchase_id'),
            self::file($row) ?? throw new RuntimeException('A stored file of a purchase has no file'),
            $role ?? throw new RuntimeException('A stored file of a purchase has no role'),
            self::moment($row, 'created_at') ?? throw new RuntimeException('A stored file has no time'),
        );
    }

    public static function time(DateTimeImmutable $time): string
    {
        return $time->setTimezone(new DateTimeZone('UTC'))->format(self::TIME);
    }

    /** @param array<array-key, mixed> $row */
    private static function file(array $row): ?FileRef
    {
        $fileId = self::nullableString($row, 'file_id');

        return $fileId === null ? null : FileRef::restore(
            $fileId,
            self::string($row, 'file_path'),
            self::string($row, 'file_name'),
            self::nullableString($row, 'media_type'),
            self::int($row, 'size'),
        );
    }

    /**
     * @param array<array-key, mixed> $row
     * @throws RuntimeException an amount that is none
     */
    private static function money(array $row, string $prefix): ?Money
    {
        $minor = self::int($row, "{$prefix}_minor");
        $code = self::nullableString($row, "{$prefix}_currency");
        if ($minor === null || $code === null) {
            return null;
        }
        $currency = Currency::from($code);
        if (!$currency instanceof Currency) {
            throw new RuntimeException('A stored amount has no currency');
        }

        return Money::ofMinor($minor, $currency);
    }

    /**
     * @param array<array-key, mixed> $row
     * @throws RuntimeException a weight that is none
     */
    private static function weight(array $row): ?Weight
    {
        $grams = self::int($row, 'weight_grams');
        if ($grams === null) {
            return null;
        }
        $weight = Weight::from($grams, self::string($row, 'weight_from'), []);

        return $weight instanceof Weight ? $weight : throw new RuntimeException('A stored weight is not a weight');
    }

    /** @param array<array-key, mixed> $row */
    private static function string(array $row, string $column): string
    {
        $value = $row[$column] ?? null;

        return is_string($value) ? $value : throw new RuntimeException("A stored row has no $column");
    }

    /** @param array<array-key, mixed> $row */
    private static function nullableString(array $row, string $column): ?string
    {
        $value = $row[$column] ?? null;

        return is_string($value) ? $value : null;
    }

    /** @param array<array-key, mixed> $row */
    private static function int(array $row, string $column): ?int
    {
        $value = $row[$column] ?? null;

        return is_int($value) ? $value : (is_string($value) && ctype_digit($value) ? (int) $value : null);
    }

    /** @param array<array-key, mixed> $row */
    private static function day(array $row, string $column): ?Day
    {
        $value = self::nullableString($row, $column);

        return $value === null ? null : Day::from($value);
    }

    /** @param array<array-key, mixed> $row */
    public static function moment(array $row, string $column): ?DateTimeImmutable
    {
        $value = self::nullableString($row, $column);
        if ($value === null) {
            return null;
        }
        $time = DateTimeImmutable::createFromFormat(self::READ, $value, new DateTimeZone('UTC'));

        return $time === false ? null : $time;
    }
}
