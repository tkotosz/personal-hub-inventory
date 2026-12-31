<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

use App\Application\Shared\ItemInput;
use App\Application\Shared\MoneyInput;
use App\Application\Shared\PurchaseInput;
use App\Application\Shared\WeightInput;

/**
 * GraphQL's arguments read into the use cases' inputs. GraphQL has checked their types already;
 * these only read them (a missing optional one is null).
 */
final readonly class Arguments
{
    /** @param array<string, mixed> $args */
    public static function string(array $args, string $name): ?string
    {
        return is_string($args[$name] ?? null) ? $args[$name] : null;
    }

    /** @param array<string, mixed> $args */
    public static function int(array $args, string $name): ?int
    {
        return is_int($args[$name] ?? null) ? $args[$name] : null;
    }

    /** @param array<string, mixed> $args */
    public static function float(array $args, string $name): ?float
    {
        $value = $args[$name] ?? null;

        return is_float($value) || is_int($value) ? (float) $value : null;
    }

    /** @param array<string, mixed> $args */
    public static function bool(array $args, string $name): ?bool
    {
        return is_bool($args[$name] ?? null) ? $args[$name] : null;
    }

    /**
     * @param array<string, mixed> $args
     * @return list<string>
     */
    public static function strings(array $args, string $name): array
    {
        return array_values(array_filter(is_array($args[$name] ?? null) ? $args[$name] : [], is_string(...)));
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    public static function input(array $args, string $name = 'input'): array
    {
        $input = $args[$name] ?? null;
        if (!is_array($input)) {
            return [];
        }
        $named = [];
        foreach ($input as $key => $value) {
            $named[(string) $key] = $value;
        }

        return $named;
    }

    /**
     * The fields the input names (given, null included), for an update: those left out stay.
     *
     * @param array<string, mixed> $input
     * @return list<string>
     */
    public static function given(array $input): array
    {
        return array_keys($input);
    }

    /** @param array<string, mixed> $input */
    public static function item(array $input): ItemInput
    {
        return new ItemInput(
            self::string($input, 'name'),
            self::string($input, 'brand'),
            self::string($input, 'model'),
            self::string($input, 'details'),
            self::string($input, 'serialNumber'),
            self::int($input, 'quantity'),
            self::string($input, 'category'),
            self::string($input, 'location'),
            self::string($input, 'acquired'),
            self::string($input, 'acquiredOn'),
            self::money($input, 'price'),
            self::string($input, 'warrantyUntil'),
            self::int($input, 'warrantyMonths'),
            self::string($input, 'warrantyNote'),
            self::string($input, 'returnBy'),
            self::weight($input, 'weight'),
            self::string($input, 'about'),
        );
    }

    /** @param array<string, mixed> $input */
    public static function weight(array $input, string $name): ?WeightInput
    {
        $weight = self::input($input, $name);
        $grams = self::int($weight, 'grams');

        return $grams === null ? null : new WeightInput($grams, self::string($weight, 'from') ?? '');
    }

    /** @param array<string, mixed> $input */
    public static function purchase(array $input): PurchaseInput
    {
        return new PurchaseInput(
            self::string($input, 'shop'),
            self::string($input, 'seller'),
            self::string($input, 'orderNumber'),
            self::string($input, 'orderedOn'),
            self::money($input, 'total'),
            self::string($input, 'orderLink'),
        );
    }

    /**
     * The items of a new purchase.
     *
     * @param array<string, mixed> $input
     * @return list<ItemInput>
     */
    public static function items(array $input): array
    {
        return array_map(self::item(...), self::inputs($input, 'items'));
    }

    /**
     * A list of input objects.
     *
     * @param array<string, mixed> $input
     * @return list<array<string, mixed>>
     */
    public static function inputs(array $input, string $name): array
    {
        $inputs = [];
        foreach (is_array($input[$name] ?? null) ? $input[$name] : [] as $one) {
            $inputs[] = is_array($one) ? self::named($one) : [];
        }

        return $inputs;
    }

    /** @param array<string, mixed> $input */
    public static function money(array $input, string $name): ?MoneyInput
    {
        $money = self::input($input, $name);
        $amount = self::string($money, 'amount');

        return $amount === null ? null : new MoneyInput($amount, self::string($money, 'currency'));
    }

    /**
     * `first` (1 to 100, `$default` when not given) and the offset `after` names (0 at the start).
     *
     * @param array<string, mixed> $args
     * @return array{int<1, 100>, int<0, max>}
     */
    public static function paging(array $args, int $default = 20): array
    {
        $first = max(1, min(100, self::int($args, 'first') ?? $default));
        $cursor = self::string($args, 'after') ?? '';
        // false is an answer here, not a failure: a cursor that is not ours
        $after = base64_decode($cursor, true); // @phpstan-ignore theCodingMachineSafe.function
        $offset = is_string($after) && ctype_digit($after) ? (int) $after : 0;

        return [$first, max(0, $offset)];
    }

    /** The cursor of the page that starts at an offset (paging() reads it). */
    public static function cursor(int $offset): string
    {
        return base64_encode((string) $offset);
    }

    /**
     * @param array<mixed> $values
     * @return array<string, mixed>
     */
    private static function named(array $values): array
    {
        $named = [];
        foreach ($values as $key => $value) {
            $named[(string) $key] = $value;
        }

        return $named;
    }
}
