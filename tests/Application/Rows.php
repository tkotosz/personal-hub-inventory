<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\Shared\ItemInput;
use App\Application\Shared\MoneyInput;
use App\Application\Shared\PurchaseInput;
use App\Application\Shared\WeightInput;

use function Safe\preg_match;

/**
 * The scenarios' tables read into the use cases' inputs: a column per field, an empty cell for a
 * field not given. An amount is written `24.99 EUR`, or without a currency (the owner's).
 */
final readonly class Rows
{
    /** @param array<string, string> $row */
    public static function item(array $row): ItemInput
    {
        $text = static fn (string $field): ?string => ($row[$field] ?? '') === '' ? null : $row[$field];
        $number = static fn (string $field): ?int => ($row[$field] ?? '') === '' ? null : (int) $row[$field];

        return new ItemInput(
            $row['name'] ?? null,
            $text('brand'),
            $text('model'),
            $text('details'),
            $text('serialNumber'),
            $number('quantity'),
            $text('category'),
            $text('location'),
            $text('acquired'),
            $text('acquiredOn'),
            self::money($text('price')),
            $text('warrantyUntil'),
            $number('warrantyMonths'),
            $text('warrantyNote'),
            $text('returnBy'),
            self::weight($text('weight')),
            $text('about'),
        );
    }

    /** `940 MAKER` (grams, and where they are from), or null. */
    public static function weight(?string $text): ?WeightInput
    {
        $parts = explode(' ', $text ?? '');

        return $text === null ? null : new WeightInput((int) $parts[0], $parts[1] ?? '');
    }

    /**
     * A change: the fields of the row given, an empty cell as null (cleared).
     *
     * @param array<string, string> $row
     */
    public static function change(array $row): ItemInput
    {
        return self::item($row);
    }

    /** @param array<string, string> $row */
    public static function purchase(array $row): PurchaseInput
    {
        $text = static fn (string $field): ?string => ($row[$field] ?? '') === '' ? null : $row[$field];

        return new PurchaseInput(
            $row['shop'] ?? null,
            $text('seller'),
            $text('orderNumber'),
            $text('orderedOn'),
            self::money($text('total')),
            $text('orderLink'),
        );
    }

    /** `24.99 EUR`, `8 990` (the owner's currency), or null. */
    public static function money(?string $text): ?MoneyInput
    {
        if ($text === null) {
            return null;
        }
        if (preg_match('/^(.*\S)\s+([A-Z]{3})$/', $text, $parts) === 1 && isset($parts[1], $parts[2])) {
            return new MoneyInput($parts[1], $parts[2]);
        }

        return new MoneyInput($text);
    }
}
