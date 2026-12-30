<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use RuntimeException;

/**
 * Where the orders and the mails waiting to be read are kept. Every change of an order is announced
 * in the same transaction: `inventory.order.<event>` (thin, the id); and each of its mails, once, as
 * `inventory.orderMail.settled` (the mail's id in the owner's mailbox) when the order holds what it
 * said, so a rule can take it out of the inbox. It can be down, as a database can: that throws.
 */
interface Orders
{
    /** @throws RuntimeException */
    public function order(string $id): ?Order;

    /**
     * The orders not closed, the latest ordered first.
     *
     * @return list<Order>
     * @throws RuntimeException
     */
    public function open(): array;

    /**
     * The orders closed since a moment, the latest closed first.
     *
     * @return list<Order>
     * @throws RuntimeException
     */
    public function closedSince(DateTimeImmutable $since): array;

    /**
     * Keeps a new or changed order: `inventory.order.$event` (`created`, `updated`, `arrived`,
     * `closed`, `reopened`); with the mail that told of it done in the same transaction.
     *
     * @throws RuntimeException
     */
    public function save(Order $order, string $event, ?WaitingMail $read = null): void;

    /**
     * Keeps an order that took in a stray, and removes the stray (`inventory.order.merged`, its id and
     * `into`).
     *
     * @throws RuntimeException
     */
    public function merge(Order $order, Order $stray): void;

    /**
     * Keeps what was put away in one transaction: the purchase when it is a new one, the items, the
     * order (`inventory.order.closed`, or `updated` when the rest is still to come).
     *
     * @param list<Item> $items
     * @throws RuntimeException
     */
    public function putAway(Order $order, ?Purchase $new, array $items): void;

    /**
     * Sends a notification of an order once: kept as sent with `inventory.notification.requested`.
     *
     * @throws RuntimeException
     */
    public function notify(Order $order, Notification $notification): void;

    /**
     * Since when the mails are not read; null when they are.
     *
     * @throws RuntimeException
     */
    public function readingStop(): ?ReadingStop;

    /**
     * Keeps it in place of the one before, with the notification that tells of it
     * (`inventory.notification.requested`) in the same transaction.
     *
     * @throws RuntimeException
     */
    public function keepReadingStop(ReadingStop $stop, ?Notification $tell = null): void;

    /** @throws RuntimeException */
    public function readingGoesOn(): void;

    /**
     * Keeps a mail to be read; false when that mail was given before.
     *
     * @throws RuntimeException
     */
    public function addMail(WaitingMail $mail): bool;

    /**
     * The mails to read now, the oldest received first.
     *
     * @return list<WaitingMail>
     * @throws RuntimeException
     */
    public function mailsToRead(DateTimeImmutable $now, int $most): array;

    /**
     * How many mails wait to be read.
     *
     * @throws RuntimeException
     */
    public function mailsWaiting(): int;

    /** @throws RuntimeException */
    public function readLater(WaitingMail $mail): void;

    /**
     * A mail that told of no order is done: its text is forgotten, its id kept, so it is never read twice.
     *
     * @throws RuntimeException
     */
    public function mailRead(WaitingMail $mail): void;
}
