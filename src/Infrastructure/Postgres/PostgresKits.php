<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\Kit;
use App\Domain\KitDocument;
use App\Domain\Kits;
use App\Domain\Words;
use Closure;
use PDO;
use RuntimeException;
use Throwable;
use Tkotosz\CloudEventsOutbox\EventRecorder;

use function Safe\preg_match;

/**
 * The kits in the service's PostgreSQL database (`migrations/006-kits.sql`). A change and its events
 * are saved in one transaction, as in `PostgresInventory`, and with them the copies visitors of the owner's site get.
 */
final readonly class PostgresKits implements Kits
{
    private const string UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

    public function __construct(private PDO $pdo, private EventRecorder $events, private SiteCopies $copies)
    {
    }

    public function kit(string $id): ?Kit
    {
        return preg_match(self::UUID, $id) === 1 ? $this->read('WHERE id = ?', [$id])[0] ?? null : null;
    }

    public function kits(): array
    {
        $kits = $this->read('', []);
        usort($kits, static fn (Kit $a, Kit $b): int
            => [Words::fold($a->content->name), $a->id] <=> [Words::fold($b->content->name), $b->id]);

        return $kits;
    }

    public function add(Kit $kit): void
    {
        $this->transaction(function () use ($kit): void {
            $this->execute(
                'INSERT INTO kits (id, version, name, content, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?)',
                [
                    $kit->id,
                    $kit->version,
                    $kit->content->name,
                    KitRows::content($kit->content),
                    InventoryRows::time($kit->createdAt),
                    InventoryRows::time($kit->updatedAt),
                ],
            );
            $this->announce($kit, 'created');
        });
    }

    public function save(Kit $kit): bool
    {
        $isKept = false;
        $this->transaction(function () use ($kit, &$isKept): void {
            $this->copies->hold();
            $isKept = $this->execute(
                'UPDATE kits SET version = ?, name = ?, content = ?, updated_at = ? WHERE id = ? AND version = ?',
                [
                    $kit->version,
                    $kit->content->name,
                    KitRows::content($kit->content),
                    InventoryRows::time($kit->updatedAt),
                    $kit->id,
                    $kit->version - 1,
                ],
            ) === 1;
            if ($isKept) {
                $this->copies->renew();
                $this->announce($kit, 'updated');
            }
        });

        return $isKept;
    }

    public function delete(Kit $kit): void
    {
        $this->transaction(function () use ($kit): void {
            $this->copies->hold();
            $this->execute('DELETE FROM kits WHERE id = ?', [$kit->id]);
            $this->copies->renew();
            $this->events->record('inventory.kit.deleted', $kit->id, ['id' => $kit->id]);
            $this->events->record('inventory.searchDocument.deleted', $kit->id, ['type' => 'kit', 'id' => $kit->id]);
        });
    }

    public function resendDocuments(): int
    {
        $kits = $this->kits();
        $this->transaction(function () use ($kits): void {
            foreach ($kits as $kit) {
                $this->events->record('inventory.searchDocument.updated', $kit->id, KitDocument::of($kit));
            }
        });

        return count($kits);
    }

    private function announce(Kit $kit, string $event): void
    {
        $this->events->record("inventory.kit.$event", $kit->id, ['id' => $kit->id]);
        $this->events->record('inventory.searchDocument.updated', $kit->id, KitDocument::of($kit));
    }

    /**
     * @param list<string> $values
     * @return list<Kit>
     */
    private function read(string $where, array $values): array
    {
        try {
            $statement = $this->pdo->prepare('SELECT name, ' . KitRows::COLUMNS . " FROM kits $where");
            $statement->execute($values);
            $rows = array_values(array_filter($statement->fetchAll(PDO::FETCH_ASSOC), is_array(...)));
        } catch (Throwable $exception) {
            throw new RuntimeException('The kits could not be read: ' . $exception->getMessage(), 0, $exception);
        }

        return array_map(KitRows::kit(...), $rows);
    }

    /** @param Closure(): void $work */
    private function transaction(Closure $work): void
    {
        try {
            $this->pdo->beginTransaction();
            $work();
            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw new RuntimeException('The kit could not be saved: ' . $exception->getMessage(), 0, $exception);
        }
    }

    /** @param list<string|int> $values */
    private function execute(string $sql, array $values): int
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute($values);

        return $statement->rowCount();
    }
}
