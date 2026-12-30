<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\Shared\ItemFields;
use App\Domain\Currency;
use App\Domain\InvalidInput;
use App\Domain\Money;
use App\Domain\OrderLine;
use Webmozart\Assert\Assert;

use function Safe\preg_match;

/** What the scenarios write of an order's products: `Pedals 24990; Oil* 1990` (`*`: gets used up). */
final readonly class OrderRows
{
    /** @return list<array{name: string, keeps: bool, price: string}> */
    public static function products(string $text): array
    {
        $products = [];
        foreach (explode(';', $text) as $product) {
            if (preg_match('/^\s*(\D+?)(\*?)\s*(-?\d*)\s*$/', $product, $parts) !== 1) {
                continue;
            }
            $products[] = [
                'name' => $parts[1] ?? '',
                'keeps' => ($parts[2] ?? '') === '',
                'price' => $parts[3] ?? '',
            ];
        }

        return $products;
    }

    /** @return list<OrderLine> */
    public static function lines(string $text): array
    {
        return array_map(
            static fn (array $p): OrderLine => new OrderLine($p['name'], 1, self::money($p['price']), $p['keeps']),
            self::products($text),
        );
    }

    public static function money(string $text): ?Money
    {
        $currency = Currency::from('HUF');
        Assert::isInstanceOf($currency, Currency::class);
        $money = ItemFields::money(Rows::money($text === '' ? null : $text), $currency, []);
        Assert::false($money instanceof InvalidInput, "No amount: $text");

        return $money;
    }
}
