<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Domain\Ids;

/**
 * Ids the tests can predict: UUIDs counted up from 1 (`01a27107-0000-7000-8000-000000000001`), in
 * the order things are made; sorted, they keep that order, as UUIDv7 ids do.
 */
final class SequenceIds implements Ids
{
    private int $next = 1;

    public function next(): string
    {
        return sprintf('01a27107-0000-7000-8000-%012d', $this->next++);
    }
}
