<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use DateTimeZone;

/**
 * What the owner is told of an order, each once: a parcel is ready to pick up (with the code and
 * the last day), the day before that last day, everything was delivered and waits to be put away,
 * the shop canceled it (which closed it), and it is late: 3 days after the day it should have come,
 * or 21 days after it was ordered when no day is known. The day before and late go out at 09:00.
 *
 * Nothing is sent more than a day late, so mails read long after they came send nothing.
 */
final readonly class OrderAlerts
{
    public const string AT = '09:00';
    public const int LATE_AFTER = 3;
    public const int LATE_WITHOUT_DAY = 21;

    /** @return list<Notification> those due now and not sent before */
    public static function due(Order $order, DateTimeImmutable $now, DateTimeZone $zone): array
    {
        $due = [];
        foreach ($order->isOpen() ? self::all($order, $zone) : self::canceled($order) as [$moment, $notification]) {
            if (
                $moment <= $now && $moment > $now->modify('-1 day')
                && !in_array($notification->dedupeKey, $order->notified, true)
            ) {
                $due[] = $notification;
            }
        }

        return $due;
    }

    /** Whether it should have been there by now. */
    public static function isLate(Order $order, Day $today): bool
    {
        $status = $order->status();
        $waits = $status === OrderStatus::Ordered || $status === OrderStatus::Shipped
            || $status === OrderStatus::OutForDelivery;

        return $waits && !$today->isBefore(self::lateOn($order));
    }

    /** @return list<array{DateTimeImmutable, Notification}> */
    private static function canceled(Order $order): array
    {
        if ($order->status() !== OrderStatus::Canceled) {
            return [];
        }
        foreach ($order->mails as $mail) {
            if ($mail->kind === OrderMailKind::Canceled) {
                return [[$mail->receivedAt, self::notification(
                    $order,
                    'canceled',
                    "Canceled: {$order->shop}",
                    "Ordered on {$order->orderedOn->iso}.",
                )]];
            }
        }

        return [];
    }

    /** @return list<array{DateTimeImmutable, Notification}> */
    private static function all(Order $order, DateTimeZone $zone): array
    {
        $all = [];
        if ($order->status() === OrderStatus::Arrived) {
            $latest = null;
            foreach ($order->parcels as $parcel) {
                $latest = $latest === null || $parcel->toldAt > $latest ? $parcel->toldAt : $latest;
            }

            // the owner's own "arrived" needs no telling
            return $latest === null || $order->markedArrivedOn !== null ? [] : [[$latest, self::notification(
                $order,
                'delivered',
                "Delivered: {$order->shop}",
                'Put away what you keep.',
            )]];
        }
        foreach ($order->parcels as $parcel) {
            if ($parcel->status !== ParcelStatus::ReadyToPickUp) {
                continue;
            }
            $until = $parcel->pickupLastDay;
            $all[] = [$parcel->toldAt, self::notification(
                $order,
                "pickup:{$parcel->number}",
                "Ready to pick up: {$order->shop}",
                self::sentence([
                    $parcel->pickupPlace,
                    $parcel->pickupCode === '' ? '' : "Code {$parcel->pickupCode}",
                    $until === null ? '' : "Until {$until->iso}",
                ]),
            )];
            if ($until !== null) {
                $all[] = [$until->plusDays(-1)->at(self::AT, $zone), self::notification(
                    $order,
                    "pickup-last:{$parcel->number}:{$until->iso}",
                    "Pick it up by tomorrow: {$order->shop}",
                    self::sentence([
                        $parcel->pickupPlace,
                        $parcel->pickupCode === '' ? '' : "Code {$parcel->pickupCode}",
                        'After that it goes back',
                    ]),
                )];
            }
        }
        if ($order->status() !== OrderStatus::ReadyToPickUp) {
            $late = self::lateOn($order);
            $expected = $order->dueOn();
            $all[] = [$late->at(self::AT, $zone), self::notification(
                $order,
                "late:{$late->iso}",
                "Still not here: {$order->shop}",
                self::sentence([
                    "Ordered on {$order->orderedOn->iso}",
                    $expected === null ? '' : "Expected on {$expected->iso}",
                ]),
            )];
        }

        return $all;
    }

    private static function lateOn(Order $order): Day
    {
        return $order->dueOn()?->plusDays(self::LATE_AFTER) ?? $order->orderedOn->plusDays(self::LATE_WITHOUT_DAY);
    }

    private static function notification(Order $order, string $key, string $title, string $text): Notification
    {
        return new Notification("order:{$order->id}:$key", $title, $text, "/orders/{$order->id}", Urgency::Normal);
    }

    /** @param list<string> $parts */
    private static function sentence(array $parts): string
    {
        return implode('. ', array_filter($parts, static fn (string $p): bool => $p !== '')) . '.';
    }
}
