<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\Inventory;
use App\Domain\Notification;
use App\Domain\Order;
use App\Domain\Orders;
use App\Domain\Purchase;
use App\Domain\ReadingStop;
use App\Domain\WaitingMail;
use Closure;
use DateTimeImmutable;
use PDO;
use RuntimeException;
use Throwable;
use Tkotosz\CloudEventsOutbox\EventRecorder;

use function Safe\preg_match;

/**
 * The orders in the service's PostgreSQL database (`migrations/003-orders.sql`,
 * `004-reading-stop.sql`). A change and its events are saved in one transaction, as in
 * `PostgresInventory`, whose own transaction joins this one when things are put away.
 */
final readonly class PostgresOrders implements Orders
{
    private const string UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

    public function __construct(private PDO $pdo, private EventRecorder $events, private Inventory $inventory)
    {
    }

    public function order(string $id): ?Order
    {
        return preg_match(self::UUID, $id) === 1 ? $this->orders('id = ?', 'id', [$id])[0] ?? null : null;
    }

    public function open(): array
    {
        return $this->orders('closed_as IS NULL', 'ordered_on DESC, created_at DESC, id DESC');
    }

    public function closedSince(DateTimeImmutable $since): array
    {
        return $this->orders(
            'closed_as IS NOT NULL AND closed_at >= ?',
            'closed_at DESC, id DESC',
            [InventoryRows::time($since)],
        );
    }

    public function save(Order $order, string $event, ?WaitingMail $read = null): void
    {
        $this->transaction(function () use ($order, $event, $read): void {
            $this->write($order, $event);
            if ($read !== null) {
                $this->forget($read);
            }
        });
    }

    public function merge(Order $order, Order $stray): void
    {
        $this->transaction(function () use ($order, $stray): void {
            $this->execute('DELETE FROM orders WHERE id = ?', [$stray->id]);
            $this->events->record('inventory.order.merged', $stray->id, ['id' => $stray->id, 'into' => $order->id]);
            $this->write($order, 'updated');
        });
    }

    public function putAway(Order $order, ?Purchase $new, array $items): void
    {
        $this->transaction(function () use ($order, $new, $items): void {
            if ($new !== null) {
                $this->inventory->addPurchase($new, $items);
            } else {
                foreach ($items as $item) {
                    $this->inventory->addItem($item);
                }
            }
            $this->write($order, $order->isOpen() ? 'updated' : 'closed');
        });
    }

    public function notify(Order $order, Notification $notification): void
    {
        $this->transaction(function () use ($order, $notification): void {
            // only this column: the order may have changed since it was read
            $this->execute(
                'UPDATE orders SET notified = notified || jsonb_build_array(?::text) WHERE id = ?',
                [$notification->dedupeKey, $order->id],
            );
            $this->events->record('inventory.notification.requested', $order->id, $notification->data());
        });
    }

    public function readingStop(): ?ReadingStop
    {
        $row = $this->select('SELECT ' . OrderRows::STOP_COLUMNS . ' FROM order_reading_stop')[0] ?? null;

        return $row === null ? null : OrderRows::stop($row);
    }

    public function keepReadingStop(ReadingStop $stop, ?Notification $tell = null): void
    {
        $this->transaction(function () use ($stop, $tell): void {
            $this->execute(
                'INSERT INTO order_reading_stop (since, told) VALUES (?, ?) '
                . 'ON CONFLICT (only_one) DO UPDATE SET since = EXCLUDED.since, told = EXCLUDED.told',
                [InventoryRows::time($stop->since), $stop->told],
            );
            if ($tell !== null) {
                $this->events->record('inventory.notification.requested', 'order-mails', $tell->data());
            }
        });
    }

    public function readingGoesOn(): void
    {
        $this->execute('DELETE FROM order_reading_stop', []);
    }

    public function addMail(WaitingMail $mail): bool
    {
        return $this->execute(
            'INSERT INTO order_mails (id, received_at, mail, attempts, next_try_at) VALUES (?, ?, ?, ?, ?) '
            . 'ON CONFLICT DO NOTHING',
            [
                $mail->id,
                InventoryRows::time($mail->receivedAt),
                OrderRows::waitingData($mail),
                $mail->attempts,
                InventoryRows::time($mail->nextTryAt),
            ],
        ) > 0;
    }

    public function mailsToRead(DateTimeImmutable $now, int $most): array
    {
        return array_map(OrderRows::waiting(...), $this->select(
            'SELECT ' . OrderRows::MAIL_COLUMNS . ' FROM order_mails WHERE read_at IS NULL AND next_try_at <= ? '
            . 'ORDER BY order_mails.received_at, order_mails.id LIMIT ' . max(0, $most),
            [InventoryRows::time($now)],
        ));
    }

    public function mailsWaiting(): int
    {
        $count = $this->select('SELECT COUNT(*) AS waiting FROM order_mails WHERE read_at IS NULL')[0]['waiting'] ?? 0;

        return is_numeric($count) ? (int) $count : 0;
    }

    public function readLater(WaitingMail $mail): void
    {
        $this->execute(
            'UPDATE order_mails SET attempts = ?, next_try_at = ? WHERE id = ?',
            [$mail->attempts, InventoryRows::time($mail->nextTryAt), $mail->id],
        );
    }

    public function mailRead(WaitingMail $mail): void
    {
        $this->forget($mail);
    }

    private function forget(WaitingMail $mail): void
    {
        $this->execute('UPDATE order_mails SET mail = NULL, read_at = now() WHERE id = ?', [$mail->id]);
    }

    /** Kept, announced, and the mails it holds settled. */
    private function write(Order $order, string $event): void
    {
        $settled = $order->mailsToSettle();
        $this->keep($settled === [] ? $order : $order->withMailsSettled());
        $this->events->record("inventory.order.$event", $order->id, ['id' => $order->id]);
        foreach ($settled as $mail) {
            $this->events->record('inventory.orderMail.settled', $mail, ['id' => $mail, 'orderId' => $order->id]);
        }
    }

    private function keep(Order $order): void
    {
        $row = OrderRows::orderRow($order);
        $columns = array_keys($row);
        $this->execute(
            sprintf(
                'INSERT INTO orders (%s) VALUES (%s) ON CONFLICT (id) DO UPDATE SET %s',
                implode(', ', $columns),
                implode(', ', array_fill(0, count($columns), '?')),
                implode(', ', array_map(static fn (string $c): string => "$c = EXCLUDED.$c", array_slice($columns, 1))),
            ),
            array_values($row),
        );
    }

    /**
     * @param list<string> $values
     * @return list<Order>
     */
    private function orders(string $condition, string $sorted, array $values = []): array
    {
        // the names in ORDER BY are the table's columns, not the texts selected under the same names
        $by = implode(', ', array_map(static fn (string $c): string => "orders.$c", explode(', ', $sorted)));

        return array_map(OrderRows::order(...), $this->select(
            'SELECT ' . OrderRows::ORDER_COLUMNS . " FROM orders WHERE $condition ORDER BY $by",
            $values,
        ));
    }

    /** @param Closure(): void $work */
    private function transaction(Closure $work): void
    {
        $outer = !$this->pdo->inTransaction();
        try {
            if ($outer) {
                $this->pdo->beginTransaction();
            }
            $work();
            if ($outer) {
                $this->pdo->commit();
            }
        } catch (Throwable $exception) {
            if ($outer && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw new RuntimeException('The order could not be saved: ' . $exception->getMessage(), 0, $exception);
        }
    }

    /**
     * @param list<string|int|null> $values
     * @return list<array<array-key, mixed>>
     */
    private function select(string $sql, array $values = []): array
    {
        try {
            $statement = $this->pdo->prepare($sql);
            $statement->execute($values);

            return array_values(array_filter($statement->fetchAll(PDO::FETCH_ASSOC), is_array(...)));
        } catch (Throwable $exception) {
            throw new RuntimeException('The orders could not be read: ' . $exception->getMessage(), 0, $exception);
        }
    }

    /** @param list<string|int|null> $values */
    private function execute(string $sql, array $values): int
    {
        try {
            $statement = $this->pdo->prepare($sql);
            $statement->execute($values);

            return $statement->rowCount();
        } catch (Throwable $exception) {
            throw new RuntimeException('The orders could not be saved: ' . $exception->getMessage(), 0, $exception);
        }
    }
}
