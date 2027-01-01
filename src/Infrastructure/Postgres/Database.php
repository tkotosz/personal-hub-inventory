<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use Closure;
use PDO;
use RuntimeException;
use Throwable;

/** The service's database for the adapters of the owner's site: questions, changes, and changes that go together. */
final readonly class Database
{
    public function __construct(private PDO $pdo)
    {
    }

    /**
     * @param list<string|int|null> $values
     * @return list<array<array-key, mixed>>
     * @throws RuntimeException
     */
    public function rows(string $sql, array $values = []): array
    {
        try {
            $statement = $this->pdo->prepare($sql);
            $statement->execute($values);

            return array_values(array_filter($statement->fetchAll(PDO::FETCH_ASSOC), is_array(...)));
        } catch (Throwable $exception) {
            throw new RuntimeException('The site could not be read: ' . $exception->getMessage(), 0, $exception);
        }
    }

    /**
     * @param list<string|int|null> $values
     * @throws RuntimeException
     */
    public function change(string $sql, array $values = []): void
    {
        try {
            $this->pdo->prepare($sql)->execute($values);
        } catch (Throwable $exception) {
            throw new RuntimeException('The site could not be saved: ' . $exception->getMessage(), 0, $exception);
        }
    }

    /**
     * @template T
     * @param Closure(): T $work
     * @return T
     * @throws RuntimeException
     */
    public function together(Closure $work): mixed
    {
        try {
            $this->pdo->beginTransaction();
            $result = $work();
            $this->pdo->commit();

            return $result;
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw new RuntimeException('The site could not be saved: ' . $exception->getMessage(), 0, $exception);
        }
    }

    /** @param array<array-key, mixed> $row */
    public static function text(array $row, string $column): string
    {
        return self::textOrNull($row, $column) ?? throw new RuntimeException("A stored row has no $column");
    }

    /** @param array<array-key, mixed> $row */
    public static function textOrNull(array $row, string $column): ?string
    {
        return is_string($row[$column] ?? null) ? $row[$column] : null;
    }

    /** @param array<array-key, mixed> $row */
    public static function int(array $row, string $column): int
    {
        return is_int($row[$column] ?? null)
            ? $row[$column]
            : throw new RuntimeException("A stored row has no $column");
    }

    /** @param list<mixed> $values one or more */
    public static function marks(array $values, string $type): string
    {
        return implode(', ', array_fill(0, count($values), "CAST(? AS $type)"));
    }
}
