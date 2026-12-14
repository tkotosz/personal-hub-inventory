<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\PartialDate;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** A day, a month or a year, and the first day each starts on. */
final class PartialDateTest extends TestCase
{
    /** @return iterable<string, array{string, string, ?string}> */
    public static function dates(): iterable
    {
        yield 'a day' => ['2024-03-15', '2024-03-15', '2024-03-15'];
        yield 'a month' => ['2024-03', '2024-03-01', null];
        yield 'a year' => ['2015', '2015-01-01', null];
        yield 'a leap day' => ['2024-02-29', '2024-02-29', '2024-02-29'];
    }

    #[DataProvider('dates')]
    public function testADate(string $text, string $firstDay, ?string $day): void
    {
        $date = PartialDate::from($text);

        self::assertInstanceOf(PartialDate::class, $date);
        self::assertSame($firstDay, $date->firstDay()->iso);
        self::assertSame($day, $date->day()?->iso);
        self::assertSame($text, $date->asString());
    }

    /** @return iterable<string, array{string}> */
    public static function none(): iterable
    {
        yield 'no such day' => ['2023-02-29'];
        yield 'no such month' => ['2024-13'];
        yield 'another format' => ['15.03.2024'];
        yield 'too early' => ['1799'];
        yield 'a day without a month' => ['2024--15'];
    }

    #[DataProvider('none')]
    public function testNoDate(string $text): void
    {
        self::assertNull(PartialDate::from($text));
    }
}
