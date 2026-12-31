<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

/**
 * Where the kits are kept, each written and read whole. Every change is announced in the same
 * transaction: `inventory.kit.<event>` (thin, the id) and the kit's search document. It can be down:
 * that throws.
 */
interface Kits
{
    /**
     * A kit by id; null when there is none.
     *
     * @throws RuntimeException
     */
    public function kit(string $id): ?Kit;

    /**
     * Every kit, by name.
     *
     * @return list<Kit>
     * @throws RuntimeException
     */
    public function kits(): array;

    /**
     * Keeps a new kit (`created`).
     *
     * @throws RuntimeException
     */
    public function add(Kit $kit): void;

    /**
     * Keeps a changed kit (`updated`), when the one kept is the version just before it.
     *
     * @return bool false: it was changed or deleted since, and nothing is kept
     * @throws RuntimeException
     */
    public function save(Kit $kit): bool;

    /**
     * Removes a kit for good (`deleted`); its items stay.
     *
     * @throws RuntimeException
     */
    public function delete(Kit $kit): void;

    /**
     * Announces the search document of every kit again, for a reindex.
     *
     * @return int how many
     * @throws RuntimeException
     */
    public function resendDocuments(): int;
}
