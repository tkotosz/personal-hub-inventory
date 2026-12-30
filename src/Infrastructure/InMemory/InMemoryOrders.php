<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\Notification;
use App\Domain\Order;
use App\Domain\Orders;
use App\Domain\Purchase;
use App\Domain\ReadingStop;
use App\Domain\WaitingMail;
use DateTimeImmutable;

/**
 * The orders in memory, beside the in-memory inventory: for the application tests. What a real store
 * announces is listed there (`announced`, `notifications`).
 */
final class InMemoryOrders implements Orders
{
    /** @var array<string, Order> */
    private array $orders = [];

    /** @var array<string, WaitingMail|null> by the mail's id; null once it was read */
    private array $mails = [];

    private ?ReadingStop $stop = null;

    public function __construct(private readonly InMemoryInventory $inventory)
    {
    }

    public function order(string $id): ?Order
    {
        return $this->orders[$id] ?? null;
    }

    public function open(): array
    {
        $open = array_values(array_filter($this->orders, static fn (Order $o): bool => $o->isOpen()));
        usort($open, static fn (Order $a, Order $b): int => [$b->orderedOn->iso, $b->createdAt, $b->id]
            <=> [$a->orderedOn->iso, $a->createdAt, $a->id]);

        return $open;
    }

    public function closedSince(DateTimeImmutable $since): array
    {
        $closed = array_values(array_filter(
            $this->orders,
            static fn (Order $o): bool => !$o->isOpen() && $o->closedAt >= $since,
        ));
        usort($closed, static fn (Order $a, Order $b): int => [$b->closedAt, $b->id] <=> [$a->closedAt, $a->id]);

        return $closed;
    }

    public function save(Order $order, string $event, ?WaitingMail $read = null): void
    {
        $settled = $order->mailsToSettle();
        $this->orders[$order->id] = $settled === [] ? $order : $order->withMailsSettled();
        $this->inventory->announced[] = "inventory.order.$event {$order->id}";
        foreach ($settled as $mail) {
            $this->inventory->announced[] = "inventory.orderMail.settled $mail";
        }
        if ($read !== null) {
            $this->mailRead($read);
        }
    }

    public function merge(Order $order, Order $stray): void
    {
        unset($this->orders[$stray->id]);
        $this->inventory->announced[] = "inventory.order.merged {$stray->id}";
        $this->save($order, 'updated');
    }

    public function putAway(Order $order, ?Purchase $new, array $items): void
    {
        if ($new !== null) {
            $this->inventory->addPurchase($new, $items);
        } else {
            foreach ($items as $item) {
                $this->inventory->addItem($item);
            }
        }
        $this->save($order, $order->isOpen() ? 'updated' : 'closed');
    }

    public function notify(Order $order, Notification $notification): void
    {
        $this->orders[$order->id] = ($this->orders[$order->id] ?? $order)->withNotified($notification->dedupeKey);
        $this->inventory->notifications[] = $notification;
    }

    public function readingStop(): ?ReadingStop
    {
        return $this->stop;
    }

    public function keepReadingStop(ReadingStop $stop, ?Notification $tell = null): void
    {
        $this->stop = $stop;
        if ($tell !== null) {
            $this->inventory->notifications[] = $tell;
        }
    }

    public function readingGoesOn(): void
    {
        $this->stop = null;
    }

    public function addMail(WaitingMail $mail): bool
    {
        if (array_key_exists($mail->id, $this->mails)) {
            return false;
        }
        $this->mails[$mail->id] = $mail;

        return true;
    }

    public function mailsToRead(DateTimeImmutable $now, int $most): array
    {
        $waiting = array_values(array_filter(
            $this->mails,
            static fn (?WaitingMail $m): bool => $m !== null && $m->nextTryAt <= $now,
        ));
        usort($waiting, static fn (WaitingMail $a, WaitingMail $b): int
            => [$a->receivedAt, $a->id] <=> [$b->receivedAt, $b->id]);

        return array_slice($waiting, 0, max(0, $most));
    }

    public function mailsWaiting(): int
    {
        return count(array_filter($this->mails, static fn (?WaitingMail $m): bool => $m !== null));
    }

    public function readLater(WaitingMail $mail): void
    {
        $this->mails[$mail->id] = $mail;
    }

    public function mailRead(WaitingMail $mail): void
    {
        $this->mails[$mail->id] = null;
    }
}
