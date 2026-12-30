<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * A mail was not read. `forNow`: the reader cannot be asked at all (no key, no connection, too many
 * requests), which says nothing about this mail; otherwise its answer for this mail was not usable.
 */
final readonly class ReadingFailed
{
    public function __construct(public string $reason, public bool $forNow)
    {
    }
}
