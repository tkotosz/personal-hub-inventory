<?php

declare(strict_types=1);

namespace App\Application\ReadOrderMails\Component;

use App\Application\ReadOrderMails\Data\MailsRead;
use App\Application\ReadOrderMails\Data\ReadingRound;
use App\Application\Shared\OwnerClock;
use App\Domain\Category;
use App\Domain\Day;
use App\Domain\Ids;
use App\Domain\Inventory;
use App\Domain\MailReader;
use App\Domain\NotAnOrder;
use App\Domain\Order;
use App\Domain\OrderMail;
use App\Domain\OrderMailFacts;
use App\Domain\OrderMailKind;
use App\Domain\OrderMatching;
use App\Domain\OrderNumber;
use App\Domain\Orders;
use App\Domain\OrderStatus;
use App\Domain\ReadingFailed;
use App\Domain\ShopName;
use App\Domain\WaitingMail;
use DateTimeImmutable;

/**
 * The mails waiting, the oldest first: each read, then told to the order it is about, or made a new
 * order. An order already in the inventory as a purchase is not made again. A mail nobody could
 * read becomes an order for the owner to look at. When the reader cannot be asked at all, the round
 * stops and the mails wait. The store can be down: that throws.
 */
final readonly class ReadWaitingMails
{
    /** a round is a part of the worker's: a longer one would keep it from its other work */
    private const int MOST = 10;
    /** how long after it was closed an order still takes the mails that name it */
    private const string CLOSED_LATELY = '-60 days';

    public function __construct(
        private Orders $orders,
        private Inventory $inventory,
        private MailReader $reader,
        private Ids $ids,
        private OwnerClock $clock,
    ) {
    }

    public function __invoke(ReadingRound $round): MailsRead
    {
        $categories = array_map(
            static fn (Category $c): string => $c->name->asString(),
            $this->inventory->categories(),
        );
        $count = 0;
        foreach ($this->orders->mailsToRead($this->clock->now(), self::MOST) as $mail) {
            $shops = array_map(static fn (Order $o): string => $o->shop, $this->orders->open());
            $read = $this->reader->read($mail, array_values(array_unique($shops)), $categories);
            if ($read instanceof ReadingFailed && $read->forNow) {
                return new MailsRead($count, $read->reason);
            }
            match (true) {
                $read instanceof OrderMailFacts => $this->keep($read, $mail),
                $read instanceof NotAnOrder => $this->orders->mailRead($mail),
                $read instanceof ReadingFailed => $this->failed($mail),
            };
            ++$count;
        }

        return new MailsRead($count, null);
    }

    private function keep(OrderMailFacts $facts, WaitingMail $mail): void
    {
        $now = $this->clock->now();
        $day = $this->dayOf($mail);
        // read now, not before the reader was asked: the owner may have changed one meanwhile
        $orders = [...$this->orders->open(), ...$this->orders->closedSince($now->modify(self::CLOSED_LATELY))];
        $kept = new OrderMail($mail->id, $mail->subject, $mail->sender, $facts->kind, $mail->receivedAt);
        $order = OrderMatching::orderFor($facts, $mail->receivedAt, $day, $orders);
        if ($order === null) {
            if (!self::makesAnOrder($facts) || $this->isPurchase($facts)) {
                $this->orders->mailRead($mail);

                return;
            }
            $told = Order::fromMail($this->ids->next(), $facts, $kept, $day, $now);
            $this->orders->save($told, 'created', $mail);
        } else {
            $told = $order->told($facts, $kept, $day, $now);
            $this->orders->save($told, self::event($order, $told), $mail);
        }
        $stray = OrderMatching::strayOf($told, $facts, $orders);
        if ($stray !== null) {
            // as it was kept: its mails are settled already
            $saved = $this->orders->order($told->id) ?? $told;
            $this->orders->merge($saved->with($stray, $now), $stray);
        }
    }

    /** Not readable: again later, or, after the last try, an order that says so. */
    private function failed(WaitingMail $mail): void
    {
        $now = $this->clock->now();
        $later = $mail->later($now);
        if ($later !== null) {
            $this->orders->readLater($later);

            return;
        }
        $kept = new OrderMail($mail->id, $mail->subject, $mail->sender, OrderMailKind::Other, $mail->receivedAt);
        $facts = new OrderMailFacts(OrderMailKind::Other, $mail->sender === '' ? $mail->address : $mail->sender);
        $order = Order::fromMail($this->ids->next(), $facts, $kept, $this->dayOf($mail), $now);
        $this->orders->save($order->unread(), 'created', $mail);
    }

    /** A mail about an order nobody knows makes one, unless it tells of nothing to wait for. */
    private static function makesAnOrder(OrderMailFacts $facts): bool
    {
        return match ($facts->kind) {
            OrderMailKind::Canceled, OrderMailKind::Other => false,
            OrderMailKind::Invoice => $facts->orderNumber !== '',
            default => true,
        };
    }

    private function isPurchase(OrderMailFacts $facts): bool
    {
        foreach ($this->inventory->purchases() as $purchase) {
            if (
                OrderNumber::same($purchase->facts->orderNumber ?? '', $facts->orderNumber)
                && ShopName::same($purchase->facts->shop, $facts->shop)
            ) {
                return true;
            }
        }

        return false;
    }

    private static function event(Order $before, Order $after): string
    {
        return match (true) {
            $before->isOpen() && !$after->isOpen() => 'closed',
            $before->status() !== OrderStatus::Arrived && $after->status() === OrderStatus::Arrived => 'arrived',
            default => 'updated',
        };
    }

    private function dayOf(WaitingMail $mail): Day
    {
        return Day::ofMoment($mail->receivedAt, $this->clock->zone);
    }
}
