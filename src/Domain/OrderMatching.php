<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/**
 * Which order a mail is about. By its order number (of the same shop, or a long one), else by its
 * parcel number, else, for a mail with neither known (most couriers' mails), by the sender: the one
 * open order of that shop the courier has not named a parcel of, or, of several, the one whose
 * own "shipped" mail came within some hours. When that does not decide it, nobody guesses: the
 * parcel becomes a stray, and the owner says where it belongs.
 */
final readonly class OrderMatching
{
    /** a number at least this long is the same order whatever the shop is called */
    private const int LONG_NUMBER = 6;
    /** how far apart the shop's "shipped" mail and the courier's first mail may come */
    private const int HOURS_APART = 12;
    /** how long after the order a mail without any number may still be about it */
    private const int DAYS_OPEN = 60;

    /** @param list<Order> $orders open ones, and those closed lately */
    public static function orderFor(OrderMailFacts $facts, DateTimeImmutable $at, Day $day, array $orders): ?Order
    {
        // an open one before a closed one
        usort($orders, static fn (Order $a, Order $b): int => $b->isOpen() <=> $a->isOpen());
        if ($facts->orderNumber !== '') {
            foreach ($orders as $order) {
                if (self::hasNumber($order, $facts)) {
                    return $order;
                }
            }
        }
        foreach ($orders as $order) {
            if ($order->hasParcel($facts->parcelNumber)) {
                return $order;
            }
        }
        if ($facts->orderNumber !== '') {
            return null;
        }
        $waiting = array_values(array_filter(
            $orders,
            static fn (Order $o): bool => $o->isOpen()
                && $facts->isOf($o->shop)
                && $o->orderedOn->daysUntil($day) <= self::DAYS_OPEN,
        ));
        if ($facts->kind === OrderMailKind::Ordered) {
            // a confirmation without a number is a new order, unless only the parcel was known so far
            $waiting = array_values(array_filter($waiting, static fn (Order $o): bool => $o->isStray()));
        } elseif ($facts->isFromCourier()) {
            $waiting = array_values(array_filter($waiting, static fn (Order $o): bool => $o->awaitsCourier()));
        }
        if (count($waiting) > 1 && $facts->isFromCourier()) {
            $waiting = array_values(array_filter(
                $waiting,
                static fn (Order $o): bool => $o->shippedAt !== null && self::isNear($o->shippedAt, $at),
            ));
        }

        return count($waiting) === 1 ? $waiting[0] : null;
    }

    /**
     * The stray that belongs to an order just told as shipped: the courier's mail often comes some
     * minutes or hours before the shop's. Only when it is the one stray it can be.
     *
     * @param OrderMailFacts $facts what the mail said that told of the order
     * @param list<Order> $orders
     */
    public static function strayOf(Order $order, OrderMailFacts $facts, array $orders): ?Order
    {
        if ($order->isStray()) {
            return null;
        }
        $strays = array_values(array_filter(
            $orders,
            static fn (Order $o): bool => $o->id !== $order->id && $o->isOpen() && $o->isStray(),
        ));
        foreach ($strays as $stray) {
            foreach ($stray->parcels as $parcel) {
                if ($order->hasParcel($parcel->number)) {
                    return $stray;
                }
            }
        }
        if ($order->shippedAt === null || !$order->awaitsCourier() || !$order->isOpen()) {
            return null;
        }
        $near = array_values(array_filter(
            $strays,
            static fn (Order $o): bool => (ShopName::same($o->shop, $order->shop) || $facts->isOf($o->shop))
                && $o->shippedAt !== null && self::isNear($o->shippedAt, $order->shippedAt),
        ));

        return count($near) === 1 ? $near[0] : null;
    }

    /**
     * The orders a stray may belong to: the open ones of its shop; when there is none (the courier may
     * name the shop's company), all the open ones.
     *
     * @param list<Order> $orders
     * @return list<Order>
     */
    public static function mayBelongTo(Order $stray, array $orders): array
    {
        if (!$stray->isOpen() || !$stray->isStray()) {
            return [];
        }

        $open = array_values(array_filter(
            $orders,
            static fn (Order $o): bool => $o->id !== $stray->id && $o->isOpen() && !$o->isStray(),
        ));
        $sameShop = array_values(array_filter(
            $open,
            static fn (Order $o): bool => ShopName::same($o->shop, $stray->shop),
        ));

        return $sameShop === [] ? $open : $sameShop;
    }

    private static function hasNumber(Order $order, OrderMailFacts $facts): bool
    {
        return $order->orderNumber !== null
            && OrderNumber::same($order->orderNumber, $facts->orderNumber)
            && (mb_strlen(OrderNumber::key($facts->orderNumber)) >= self::LONG_NUMBER
                || $facts->isOf($order->shop));
    }

    private static function isNear(DateTimeImmutable $one, DateTimeImmutable $other): bool
    {
        return abs($one->getTimestamp() - $other->getTimestamp()) <= self::HOURS_APART * 3600;
    }
}
