<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\Acquisition;
use App\Domain\Day;
use App\Domain\DueReminder;
use App\Domain\Item;
use App\Domain\ItemFacts;
use App\Domain\ItemName;
use App\Domain\ItemStatus;
use App\Domain\Reminders;
use DateTimeZone;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;

/**
 * When a reminder is due: its moment (09:00 in Budapest, so 08:00 UTC in winter) has come, not
 * more than a day ago, not before the item was added, and not sent before.
 */
final class RemindersTest extends TestCase
{
    /** @return iterable<string, array{string, list<string>}> */
    public static function moments(): iterable
    {
        yield 'a minute early' => ['2026-12-01 08:59', []];
        yield 'on the moment' => ['2026-12-01 09:00', ['warranty|2026-12-31|30d']];
        yield 'within the day' => ['2026-12-02 08:59', ['warranty|2026-12-31|30d']];
        yield 'a day late' => ['2026-12-02 09:00', []];
        yield 'the last step' => ['2026-12-24 09:00', ['warranty|2026-12-31|7d']];
        yield 'the return\'s day' => ['2026-12-20 09:00', ['return|2026-12-20|0d']];
        yield 'two days before the return\'s last day' => ['2026-12-18 09:00', ['return|2026-12-20|2d']];
    }

    /** @param list<string> $keys */
    #[DataProvider('moments')]
    public function testDueAt(string $now, array $keys): void
    {
        $due = Reminders::due(self::item('2026-11-01 10:00'), self::at($now), self::zone(), []);

        self::assertSame($keys, array_map(static fn (DueReminder $r): string => $r->key(), $due));
    }

    public function testNotBeforeTheItemWasAdded(): void
    {
        $due = Reminders::due(self::item('2026-12-01 09:30'), self::at('2026-12-01 10:00'), self::zone(), []);

        self::assertSame([], $due);
    }

    public function testNotTwice(): void
    {
        $sent = ['warranty|2026-12-31|30d'];

        $due = Reminders::due(self::item('2026-11-01 10:00'), self::at('2026-12-01 09:00'), self::zone(), $sent);

        self::assertSame([], $due);
    }

    public function testTheNextOne(): void
    {
        $next = Reminders::next(self::item('2026-11-01 10:00'), self::at('2026-12-01 09:00'), self::zone());

        self::assertSame('2026-12-18 09:00', $next?->setTimezone(self::zone())->format('Y-m-d H:i'));
    }

    public function testNoneForAGoneItem(): void
    {
        $gone = self::item('2026-11-01 10:00')->gone(
            ItemStatus::Lost,
            self::day('2026-11-20'),
            null,
            self::at('2026-11-20 10:00'),
        );
        self::assertInstanceOf(Item::class, $gone);

        self::assertSame([], Reminders::due($gone, self::at('2026-12-01 09:00'), self::zone(), []));
        self::assertNull(Reminders::next($gone, self::at('2026-12-01 09:00'), self::zone()));
    }

    /** An item with a warranty until 2026-12-31 and a return window to 2026-12-20, added then. */
    private static function item(string $added): Item
    {
        $name = ItemName::from('Dishwasher');
        $facts = $name instanceof ItemName ? ItemFacts::from(
            $name,
            null,
            null,
            null,
            null,
            1,
            null,
            Acquisition::Bought,
            null,
            null,
            self::day('2026-12-31'),
            null,
            self::day('2026-12-20'),
            null,
            null,
        ) : null;
        if (!$facts instanceof ItemFacts) {
            throw new LogicException('No item');
        }

        return Item::add('01a27107-0000-7000-8000-000000000001', $facts, null, null, self::at($added));
    }

    private static function day(string $iso): Day
    {
        return Day::from($iso) ?? throw new LogicException("$iso is no day");
    }

    private static function at(string $local): DateTimeImmutable
    {
        return new DateTimeImmutable($local, self::zone());
    }

    private static function zone(): DateTimeZone
    {
        return new DateTimeZone('Europe/Budapest');
    }
}
