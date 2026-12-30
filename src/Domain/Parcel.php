<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/**
 * A parcel of an order: its number (empty when no mail gave one), the courier, where it is, the day
 * it should come, and where and until when it can be picked up. `confirmed`: the courier itself
 * named the number; a shop may give a number of its own for the same parcel.
 */
final readonly class Parcel
{
    public function __construct(
        public string $number,
        public string $courier,
        public ParcelStatus $status,
        public ?Day $expectedOn,
        public string $pickupPlace,
        public string $pickupCode,
        public ?Day $pickupLastDay,
        public bool $confirmed,
        public ?Day $deliveredOn,
        public DateTimeImmutable $toldAt,
    ) {
    }

    /** A new parcel, from the first mail that tells of it. */
    public static function from(
        OrderMailFacts $facts,
        ParcelStatus $status,
        DateTimeImmutable $at,
        Day $day,
    ): self {
        return new self(
            $facts->parcelNumber,
            $facts->courier,
            $status,
            $facts->expectedOn,
            $facts->pickupPlace,
            $facts->pickupCode,
            $facts->pickupLastDay,
            $facts->isFromCourier(),
            $status === ParcelStatus::Delivered ? $day : null,
            $at,
        );
    }

    /** What another mail tells of it: a newer one says where it is now, an older one only fills gaps. */
    public function told(OrderMailFacts $facts, ParcelStatus $status, DateTimeImmutable $at, Day $day): self
    {
        $other = self::from($facts, $status, $at, $day);
        [$new, $old] = $at < $this->toldAt ? [$this, $other] : [$other, $this];
        $courierNumber = $facts->isFromCourier() || $this->number === '';

        return new self(
            $courierNumber && $facts->parcelNumber !== '' ? $facts->parcelNumber : $this->number,
            $new->courier !== '' ? $new->courier : $old->courier,
            $new->status,
            $new->expectedOn ?? $old->expectedOn,
            $new->pickupPlace !== '' ? $new->pickupPlace : $old->pickupPlace,
            $new->pickupCode !== '' ? $new->pickupCode : $old->pickupCode,
            $new->pickupLastDay ?? $old->pickupLastDay,
            $this->confirmed || $facts->isFromCourier(),
            $new->status === ParcelStatus::Delivered ? $new->deliveredOn : null,
            $new->toldAt,
        );
    }

    public function isDelivered(): bool
    {
        return $this->status === ParcelStatus::Delivered;
    }

    /** Whether a number names this parcel (spaces and case ignored). */
    public function hasNumber(string $number): bool
    {
        return $number !== '' && OrderNumber::same($this->number, $number);
    }
}
