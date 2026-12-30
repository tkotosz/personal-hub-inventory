<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\Day;
use App\Domain\OrderMailFacts;
use App\Domain\OrderMailKind;
use App\Domain\Parcel;
use App\Domain\ParcelStatus;
use LogicException;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;

/** What two mails about one parcel make together, whichever is read first. */
final class ParcelTest extends TestCase
{
    public function testAnOlderMailOnlyFillsWhatIsMissing(): void
    {
        $pickup = new OrderMailFacts(OrderMailKind::ReadyToPickUp, 'Lamp Store', parcelNumber: 'SP1', pickupCode: '47');
        $shipped = new OrderMailFacts(
            OrderMailKind::Shipped,
            'Lamp Store',
            courier: 'Swift Parcel',
            parcelNumber: 'SP1',
            expectedOn: self::day('2026-12-15'),
        );

        $parcel = Parcel::from($pickup, ParcelStatus::ReadyToPickUp, self::at('12-14'), self::day('2026-12-14'))
            ->told($shipped, ParcelStatus::Shipped, self::at('12-12'), self::day('2026-12-12'));

        self::assertSame(ParcelStatus::ReadyToPickUp, $parcel->status);
        self::assertSame('47', $parcel->pickupCode);
        self::assertSame('Swift Parcel', $parcel->courier);
        self::assertSame('2026-12-15', $parcel->expectedOn?->iso);
        self::assertEquals(self::at('12-14'), $parcel->toldAt);
    }

    private static function at(string $day): DateTimeImmutable
    {
        return new DateTimeImmutable("2026-{$day}T08:00:00Z");
    }

    private static function day(string $iso): Day
    {
        return Day::from($iso) ?? throw new LogicException("No day: $iso");
    }
}
