<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\Day;
use App\Domain\Order;
use App\Domain\OrderMailFacts;
use App\Domain\OrderMailKind;
use App\Domain\OrderMatching;
use App\Domain\OrderNumber;
use App\Domain\OrderStatus;
use App\Domain\OrderWords;
use App\Domain\ShopName;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;

/** The edges of finding a mail's order: names, numbers, words, days. The rules are the feature's. */
final class OrderMatchingTest extends TestCase
{
    #[DataProvider('shops')]
    public function testWhetherTwoNamesAreOneShop(string $one, string $other, bool $same): void
    {
        self::assertSame($same, ShopName::same($one, $other));
        self::assertSame($same, ShopName::same($other, $one));
    }

    /** @return iterable<string, array{string, string, bool}> */
    public static function shops(): iterable
    {
        yield 'the company of the brand' => ['Northwind', 'NORTHWIND Sports Kft. (Northwind)', true];
        yield 'accents and signs' => ['Kerékpár-Bolt', 'kerekpar bolt', true];
        yield 'another one' => ['Northwind', 'Southwind', false];
        yield 'too short to say' => ['AB', 'Cabinet Store', false];
        yield 'none' => ['', '', false];
        yield 'signs only' => ['--', 'Northwind', false];
    }

    public function testNumbersAreComparedAsPeopleReadThem(): void
    {
        self::assertTrue(OrderNumber::same('#BS-1001', 'bs 1001'));
        self::assertFalse(OrderNumber::same('BS-1001', 'BS-1002'));
        self::assertFalse(OrderNumber::same('', ''));
        self::assertFalse(OrderNumber::same('#', '-'));
    }

    #[DataProvider('mails')]
    public function testWhetherAMailMayBeAboutAnOrder(string $subject, string $text, bool $may): void
    {
        self::assertSame($may, OrderWords::areIn($subject, $text));
    }

    /** @return iterable<string, array{string, string, bool}> */
    public static function mails(): iterable
    {
        yield 'Hungarian, with accents' => ['Megérkezett a RENDELÉSED', '', true];
        yield 'in the text' => ['Hello', 'Your parcel is on its way', true];
        yield 'German' => ['Ihre Bestellung', '', true];
        yield 'something else' => ['Dinner on Friday?', 'At seven.', false];
    }

    public function testAShortNumberIsOnlyTheSameShopsOrder(): void
    {
        $short = self::order('Lamp Store', '1001', '2026-12-10');
        $long = self::order('Lamp Store', '100200300', '2026-12-10');

        self::assertNull(self::find(self::facts('Bike Shop', '1001'), [$short, $long]));
        self::assertSame($short, self::find(self::facts('Lamp Store', '1001'), [$short, $long]));
        self::assertSame($long, self::find(self::facts('Its Company Ltd.', '100200300'), [$short, $long]));
    }

    public function testACourierSaysNothingOfAnOldOrClosedOrder(): void
    {
        $courier = new OrderMailFacts(OrderMailKind::Shipped, 'Lamp Store', parcelNumber: 'SP1');
        $closed = self::order('Lamp Store', '1', '2026-12-10')->closed(
            OrderStatus::NeverCame,
            new DateTimeImmutable('2026-12-12'),
        );
        self::assertInstanceOf(Order::class, $closed);

        self::assertNull(self::find($courier, [self::order('Lamp Store', '1', '2026-10-14')]));
        self::assertNotNull(self::find($courier, [self::order('Lamp Store', '1', '2026-10-15')]));
        self::assertNull(self::find($courier, [$closed]));
    }

    public function testAnOpenOrderComesBeforeAClosedOneOfTheSameNumber(): void
    {
        $closed = self::order('Lamp Store', '1001', '2026-12-10')->closed(
            OrderStatus::Canceled,
            new DateTimeImmutable('2026-12-12'),
        );
        $open = self::order('Lamp Store', '1001', '2026-12-11');
        self::assertInstanceOf(Order::class, $closed);

        self::assertSame($open, self::find(self::facts('Lamp Store', '1001'), [$closed, $open]));
    }

    /** @param list<Order> $orders */
    private static function find(OrderMailFacts $facts, array $orders): ?Order
    {
        return OrderMatching::orderFor(
            $facts,
            new DateTimeImmutable('2026-12-14T08:00:00Z'),
            self::day('2026-12-14'),
            $orders,
        );
    }

    private static function facts(string $shop, string $number): OrderMailFacts
    {
        return new OrderMailFacts(OrderMailKind::Shipped, $shop, $number);
    }

    private static function order(string $shop, string $number, string $day): Order
    {
        return new Order("$shop $number $day", $shop, $number, self::day($day));
    }

    private static function day(string $iso): Day
    {
        return Day::from($iso) ?? throw new LogicException("No day: $iso");
    }
}
