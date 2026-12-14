<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\Currency;
use App\Domain\InvalidInput;
use App\Domain\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The amounts a decimal gives, in minor units, and those it refuses. */
final class MoneyTest extends TestCase
{
    /** @return iterable<string, array{string, int}> */
    public static function amounts(): iterable
    {
        yield 'whole' => ['412300', 41230000];
        yield 'two decimals' => ['24.99', 2499];
        yield 'one decimal' => ['24.9', 2490];
        yield 'zero' => ['0', 0];
        yield 'spaces between thousands' => ['412 300', 41230000];
        yield 'a no-break space' => ["412\u{a0}300", 41230000];
        yield 'a decimal comma' => ['24,99', 2499];
        yield 'spaces around' => [' 8990 ', 899000];
    }

    #[DataProvider('amounts')]
    public function testAnAmount(string $text, int $minor): void
    {
        $money = Money::from($text, self::huf(), ['amount']);

        self::assertInstanceOf(Money::class, $money);
        self::assertSame($minor, $money->minor);
    }

    /** @return iterable<string, array{string}> */
    public static function refused(): iterable
    {
        yield 'negative' => ['-5'];
        yield 'three decimals' => ['12.345'];
        yield 'words' => ['ten'];
        yield 'empty' => [''];
        yield 'a currency in it' => ['10 EUR'];
        yield 'two points' => ['1.2.3'];
        yield 'too large' => ['99999999999999'];
    }

    #[DataProvider('refused')]
    public function testNoAmount(string $text): void
    {
        self::assertInstanceOf(InvalidInput::class, Money::from($text, self::huf(), ['amount']));
    }

    public function testWrittenWithTwoDecimals(): void
    {
        self::assertSame('412300.00', Money::ofMinor(41230000, self::huf())->decimal());
        self::assertSame('0.05', Money::ofMinor(5, self::huf())->decimal());
    }

    public function testACurrencyIsThreeLetters(): void
    {
        $euro = Currency::from('eur');
        self::assertInstanceOf(Currency::class, $euro);
        self::assertSame('EUR', $euro->code);
        self::assertInstanceOf(InvalidInput::class, Currency::from('EURO'));
        self::assertInstanceOf(InvalidInput::class, Currency::from('€'));
    }

    private static function huf(): Currency
    {
        $huf = Currency::from('HUF');

        return $huf instanceof Currency ? $huf : self::fail('HUF is a currency');
    }
}
