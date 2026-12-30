<?php

declare(strict_types=1);

namespace App\Infrastructure\Claude;

use App\Domain\Currency;
use App\Domain\Day;
use App\Domain\Money;
use App\Domain\NotAnOrder;
use App\Domain\OrderLine;
use App\Domain\OrderMailFacts;
use App\Domain\OrderMailKind;
use App\Domain\WaitingMail;

use function Safe\preg_replace;

/**
 * Claude's answer read into what the mail says. The answer has the shape asked for, but its values
 * are only texts: a day that is none, an amount that is none are left out, and a long text is cut.
 */
final readonly class OrderMailAnswer
{
    private const int MOST_LINES = 100;

    private function __construct()
    {
    }

    /**
     * @param array<array-key, mixed> $answer
     * @param list<string> $shops the open orders'; one that is none of these is none
     * @param list<string> $categories a category that is none of these is no guess
     * @return OrderMailFacts|NotAnOrder|null null: the answer is not usable
     */
    public static function read(
        array $answer,
        WaitingMail $mail,
        array $shops,
        array $categories,
        Currency $default,
    ): OrderMailFacts|NotAnOrder|null {
        $kind = OrderMailKind::tryFrom(self::text($answer, 'kind'));
        if (!is_bool($answer['relevant'] ?? null) || $kind === null) {
            return null;
        }
        if (!$answer['relevant']) {
            return new NotAnOrder();
        }
        $currency = Currency::from(self::text($answer, 'currency'));
        $currency = $currency instanceof Currency ? $currency : $default;
        $lines = [];
        foreach (is_array($answer['products'] ?? null) ? $answer['products'] : [] as $product) {
            $name = is_array($product) ? self::text($product, 'name') : '';
            if (!is_array($product) || $name === '' || count($lines) === self::MOST_LINES) {
                continue;
            }
            $category = self::text($product, 'category');
            $lines[] = new OrderLine(
                $name,
                max(1, (int) (self::number($product, 'quantity') ?? 1)),
                self::money($product, 'line_price', $currency),
                ($product['keeps'] ?? null) === true,
                in_array($category, $categories, true) ? $category : null,
            );
        }

        return new OrderMailFacts(
            $kind,
            self::firstOf([self::text($answer, 'shop'), self::cut($mail->sender), self::cut($mail->address), '?']),
            self::text($answer, 'order_number', 100),
            self::text($answer, 'courier', 100),
            preg_replace('/\s+/u', '', self::text($answer, 'parcel_number', 100)),
            Day::from(self::text($answer, 'expected_day')),
            self::text($answer, 'pickup_place'),
            self::text($answer, 'pickup_code', 100),
            Day::from(self::text($answer, 'pickup_last_day')),
            self::money($answer, 'total', $currency),
            $lines,
            in_array($open = self::text($answer, 'open_order_shop'), $shops, true) ? $open : '',
        );
    }

    /** @param array<array-key, mixed> $data */
    private static function text(array $data, string $key, int $most = 200): string
    {
        return is_string($data[$key] ?? null) ? self::cut($data[$key], $most) : '';
    }

    /** One line, not longer than it may be. */
    private static function cut(string $text, int $most = 200): string
    {
        return mb_substr(trim(preg_replace('/\s+/u', ' ', $text)), 0, $most);
    }

    /** @param array<array-key, mixed> $data */
    private static function number(array $data, string $key): int|float|null
    {
        return is_int($data[$key] ?? null) || is_float($data[$key] ?? null) ? $data[$key] : null;
    }

    /** @param array<array-key, mixed> $data */
    private static function money(array $data, string $key, Currency $currency): ?Money
    {
        $number = self::number($data, $key);
        $money = $number === null ? null : Money::from(number_format($number, 2, '.', ''), $currency, []);

        return $money instanceof Money ? $money : null;
    }

    /** @param non-empty-list<string> $texts the last one is never empty */
    private static function firstOf(array $texts): string
    {
        foreach ($texts as $text) {
            if ($text !== '') {
                return $text;
            }
        }

        return '?';
    }
}
