<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/**
 * Something ordered online that the owner waits for: the shop, the day, the products, its parcels
 * and the mails that told of it. It is on its way until it arrived (every parcel delivered, or the
 * owner says so), then waits to be put away: what stays in the household becomes a purchase with
 * its items, and the order is closed. Or it was canceled, or never came.
 *
 * An order known only from a courier's mail has no number and no products ("something from X"): a
 * stray, until it is merged into the order it belongs to. Every change gives a new order.
 */
final class Order
{
    /**
     * @param list<OrderLine> $lines
     * @param list<Parcel> $parcels
     * @param list<OrderMail> $mails the oldest first
     * @param bool $needsLook what the mails said is not complete, or does not add up
     * @param list<string> $notified the notifications sent (their keys)
     */
    public function __construct(
        public readonly string $id,
        public private(set) string $shop,
        public private(set) ?string $orderNumber,
        public private(set) Day $orderedOn,
        public private(set) ?Day $expectedOn = null,
        public private(set) ?Money $total = null,
        public private(set) array $lines = [],
        public private(set) array $parcels = [],
        public private(set) array $mails = [],
        public private(set) ?DateTimeImmutable $shippedAt = null,
        public private(set) ?Day $markedArrivedOn = null,
        public private(set) ?OrderStatus $closedAs = null,
        public private(set) ?DateTimeImmutable $closedAt = null,
        public private(set) ?string $purchaseId = null,
        public private(set) bool $needsLook = false,
        public private(set) array $notified = [],
        public private(set) ?DateTimeImmutable $createdAt = null,
        public private(set) ?DateTimeImmutable $updatedAt = null,
    ) {
    }

    /** A new order, from the first mail that tells of it. */
    public static function fromMail(
        string $id,
        OrderMailFacts $facts,
        OrderMail $mail,
        Day $day,
        DateTimeImmutable $now,
    ): self {
        $number = trim($facts->orderNumber);
        // a courier's sender by the name the owner's other orders of it have
        $shop = $facts->isFromCourier() && $facts->openOrderShop !== '' ? $facts->openOrderShop : $facts->shop;
        $order = new self($id, $shop, $number === '' ? null : $number, $day, createdAt: $now);

        return $order->told($facts, $mail, $day, $now);
    }

    public function status(): OrderStatus
    {
        if ($this->closedAs !== null) {
            return $this->closedAs;
        }
        if ($this->arrivedOn() !== null) {
            return OrderStatus::Arrived;
        }
        $where = array_map(static fn (Parcel $p): ParcelStatus => $p->status, $this->parcels);

        return match (true) {
            in_array(ParcelStatus::ReadyToPickUp, $where, true) => OrderStatus::ReadyToPickUp,
            in_array(ParcelStatus::OutForDelivery, $where, true) => OrderStatus::OutForDelivery,
            $where !== [], $this->shippedAt !== null => OrderStatus::Shipped,
            default => OrderStatus::Ordered,
        };
    }

    public function isOpen(): bool
    {
        return $this->closedAs === null;
    }

    /** The day it arrived: the owner's word, or the day the last of its parcels was delivered. */
    public function arrivedOn(): ?Day
    {
        if ($this->markedArrivedOn !== null) {
            return $this->markedArrivedOn;
        }
        $last = null;
        foreach ($this->parcels as $parcel) {
            if ($parcel->deliveredOn === null) {
                return null;
            }
            $last = $last === null || $parcel->deliveredOn->isAfter($last) ? $parcel->deliveredOn : $last;
        }

        return $last;
    }

    /** The day it should be there: the latest its undelivered parcels name, else what the shop said. */
    public function dueOn(): ?Day
    {
        $latest = null;
        foreach ($this->parcels as $parcel) {
            if (!$parcel->isDelivered() && $parcel->expectedOn !== null) {
                $latest = $latest === null || $parcel->expectedOn->isAfter($latest) ? $parcel->expectedOn : $latest;
            }
        }

        return $latest ?? $this->expectedOn;
    }

    /** Known only from a courier's mail: which order it is, nobody said. */
    public function isStray(): bool
    {
        foreach ($this->mails as $mail) {
            if ($mail->kind === OrderMailKind::Ordered) {
                return false;
            }
        }

        return $this->orderNumber === null && $this->lines === [] && $this->parcels !== [];
    }

    /** Whether the courier has not named a parcel of it yet. */
    public function awaitsCourier(): bool
    {
        foreach ($this->parcels as $parcel) {
            if ($parcel->confirmed) {
                return false;
            }
        }

        return true;
    }

    public function hasParcel(string $number): bool
    {
        foreach ($this->parcels as $parcel) {
            if ($parcel->hasNumber($number)) {
                return true;
            }
        }

        return false;
    }

    /**
     * What another mail tells: gaps are filled, the parcel it is about is where the mail says, a
     * cancellation closes the order. What the owner decided (arrived, closed) stays.
     */
    public function told(OrderMailFacts $facts, OrderMail $mail, Day $day, DateTimeImmutable $now): self
    {
        $next = $this->changed($now);
        $next->mails = self::sorted([...$this->mails, $mail]);
        if ($this->isStray() && !$facts->isFromCourier()) {
            // the shop calls itself what the owner calls it; the courier may name its company
            $next->shop = $facts->shop;
        }
        $next->orderNumber ??= trim($facts->orderNumber) === '' ? null : trim($facts->orderNumber);
        $next->total ??= $facts->total;
        if (count($facts->lines) > count($this->lines) && $this->purchaseId === null) {
            $next->lines = $facts->lines;
        }
        if (!$facts->isFromCourier() && $facts->expectedOn !== null) {
            $next->expectedOn = $facts->expectedOn;
        }
        $status = $facts->kind->parcelStatus();
        if ($status !== null) {
            $next->shippedAt ??= $mail->receivedAt;
            // a shop saying "shipped" without a number tells nothing of a parcel yet
            if ($facts->parcelNumber !== '' || $status !== ParcelStatus::Shipped) {
                $next->parcels = $next->parcelsTold($facts, $status, $mail->receivedAt, $day);
            }
        }
        if ($facts->kind === OrderMailKind::Canceled && $this->isOpen()) {
            $next->closedAs = OrderStatus::Canceled;
            $next->closedAt = $now;
        }
        $next->needsLook = !$next->addsUp();

        return $next;
    }

    /** A mail that could not be read: the owner has to look at it. */
    public function unread(): self
    {
        $next = clone $this;
        $next->needsLook = true;

        return $next;
    }

    /** With what a stray knows: its parcels and mails, and what is missing here. */
    public function with(self $stray, DateTimeImmutable $now): self
    {
        $next = $this->changed($now);
        $next->mails = self::sorted([...$this->mails, ...$stray->mails]);
        // a number of the shop's own for a parcel the courier names otherwise is that parcel
        $known = $stray->parcels === []
            ? $this->parcels
            : array_values(array_filter($this->parcels, static fn (Parcel $p): bool => $p->confirmed));
        $next->parcels = [
            ...$known,
            ...array_values(array_filter($stray->parcels, fn (Parcel $p): bool => !self::among($p, $known))),
        ];
        $next->orderNumber ??= $stray->orderNumber;
        $next->total ??= $stray->total;
        $next->expectedOn ??= $stray->expectedOn;
        $next->shippedAt ??= $stray->shippedAt;
        $next->markedArrivedOn ??= $stray->markedArrivedOn;
        $next->lines = [...$this->lines, ...$stray->lines];
        $next->notified = array_values(array_unique([...$this->notified, ...$stray->notified]));
        $next->needsLook = !$next->addsUp();

        return $next;
    }

    /** Corrected by the owner. */
    public function corrected(PurchaseFacts $facts, ?Day $expectedOn, DateTimeImmutable $now): self
    {
        $next = $this->changed($now);
        $next->shop = $facts->shop;
        $next->orderNumber = $facts->orderNumber;
        $next->orderedOn = $facts->orderedOn;
        $next->total = $facts->total;
        $next->expectedOn = $expectedOn;
        $next->needsLook = false;

        return $next;
    }

    /** The owner has it in hand. */
    public function arrived(Day $on, DateTimeImmutable $now): self|NotAllowed
    {
        if (!$this->isOpen()) {
            return self::closedAlready();
        }
        $next = $this->changed($now);
        $next->markedArrivedOn = $on;

        return $next;
    }

    /**
     * What stays was put away with a purchase (none when nothing stays): closed, unless the rest is
     * still to come; then the order waits on, for its other parcels.
     *
     * @param list<int> $positions the lines that became items
     */
    public function putAway(
        array $positions,
        ?string $purchaseId,
        bool $restToCome,
        DateTimeImmutable $now,
    ): self|NotAllowed {
        if (!$this->isOpen()) {
            return self::closedAlready();
        }
        $next = $this->changed($now);
        $next->purchaseId = $purchaseId;
        $lines = [];
        foreach ($this->lines as $position => $line) {
            $lines[] = in_array($position, $positions, true) ? $line->asPutAway() : $line;
        }
        $next->lines = $lines;
        if ($restToCome) {
            $next->markedArrivedOn = null;
            $next->parcels = array_values(array_filter(
                $this->parcels,
                static fn (Parcel $p): bool => $p->status !== ParcelStatus::Delivered
                    && $p->status !== ParcelStatus::ReadyToPickUp,
            ));
        } else {
            $next->closedAs = OrderStatus::PutAway;
            $next->closedAt = $now;
        }

        return $next;
    }

    public function closed(OrderStatus $as, DateTimeImmutable $now): self|NotAllowed|InvalidInput
    {
        if (!$as->isClosed()) {
            return new InvalidInput(
                'INVALID_STATUS',
                ['input', 'as'],
                'An order is closed as PUT_AWAY, CANCELED or NEVER_CAME.',
            );
        }
        if (!$this->isOpen()) {
            return self::closedAlready();
        }
        $next = $this->changed($now);
        $next->closedAs = $as;
        $next->closedAt = $now;

        return $next;
    }

    /** Waited for again (closed by mistake). */
    public function reopened(DateTimeImmutable $now): self|NotAllowed
    {
        if ($this->isOpen()) {
            return new NotAllowed('NOT_CLOSED', 'The order is not closed.');
        }
        if ($this->purchaseId !== null) {
            return new NotAllowed('PUT_AWAY', 'The order was put away: change its purchase instead.');
        }
        $next = $this->changed($now);
        $next->closedAs = null;
        $next->closedAt = null;

        return $next;
    }

    /** A notification of it was sent. */
    public function withNotified(string $key): self
    {
        $next = clone $this;
        $next->notified = [...$this->notified, $key];

        return $next;
    }

    /**
     * The mails to be done with now: the order holds what they said, so the inbox need not. Those of an
     * open order the owner has to look at wait until it is corrected or closed.
     *
     * @return list<string>
     */
    public function mailsToSettle(): array
    {
        if ($this->isOpen() && $this->needsLook) {
            return [];
        }
        $unsettled = array_filter($this->mails, static fn (OrderMail $m): bool => !$m->settled);

        return array_values(array_map(static fn (OrderMail $m): string => $m->id, $unsettled));
    }

    /** With every mail announced as done with. */
    public function withMailsSettled(): self
    {
        $next = clone $this;
        $next->mails = array_map(static fn (OrderMail $m): OrderMail => $m->asSettled(), $this->mails);

        return $next;
    }

    /** @return list<Parcel> */
    private function parcelsTold(
        OrderMailFacts $facts,
        ParcelStatus $status,
        DateTimeImmutable $at,
        Day $day,
    ): array {
        $which = $this->parcelMeant($facts);
        if ($which === null) {
            return [...$this->parcels, Parcel::from($facts, $status, $at, $day)];
        }
        $parcels = [];
        foreach ($this->parcels as $position => $parcel) {
            $parcels[] = $position === $which ? $parcel->told($facts, $status, $at, $day) : $parcel;
        }

        return $parcels;
    }

    /**
     * The parcel a mail is about: the one of its number; for a courier's number nobody knows, the one
     * parcel the courier has not named yet; for a mail without a number, the only parcel.
     */
    private function parcelMeant(OrderMailFacts $facts): ?int
    {
        $unconfirmed = [];
        foreach ($this->parcels as $position => $parcel) {
            if ($parcel->hasNumber($facts->parcelNumber)) {
                return $position;
            }
            if (!$parcel->confirmed) {
                $unconfirmed[] = $position;
            }
        }
        if ($facts->parcelNumber === '') {
            return count($this->parcels) === 1 ? 0 : null;
        }

        return $facts->isFromCourier() && count($unconfirmed) === 1 ? $unconfirmed[0] : null;
    }

    /**
     * Whether the lines fit the total: never more than it, and shipping not more than half of it. Only
     * said when every line has a price in the total's currency.
     */
    private function addsUp(): bool
    {
        if ($this->total === null || $this->lines === []) {
            return true;
        }
        $sum = 0;
        foreach ($this->lines as $line) {
            if ($line->price === null || !$line->price->currency->equals($this->total->currency)) {
                return true;
            }
            $sum += $line->price->minor;
        }

        return $sum <= $this->total->minor && $sum * 2 >= $this->total->minor;
    }

    private function changed(DateTimeImmutable $now): self
    {
        $next = clone $this;
        $next->updatedAt = $now;

        return $next;
    }

    /** @param list<Parcel> $parcels */
    private static function among(Parcel $parcel, array $parcels): bool
    {
        foreach ($parcels as $known) {
            if ($known->hasNumber($parcel->number)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<OrderMail> $mails
     * @return list<OrderMail>
     */
    private static function sorted(array $mails): array
    {
        usort($mails, static fn (OrderMail $a, OrderMail $b): int => $a->receivedAt <=> $b->receivedAt);

        return $mails;
    }

    private static function closedAlready(): NotAllowed
    {
        return new NotAllowed('ALREADY_CLOSED', 'The order is closed already.');
    }
}
