<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * A mail was not read. `forNow`: the reader cannot be asked at all (no key, no connection, too many
 * requests), which says nothing about this mail; otherwise its answer for this mail was not usable.
 * `needs`: what the owner has to give before it can be asked again (null: it may pass by itself).
 */
final readonly class ReadingFailed
{
    public function __construct(public string $reason, public bool $forNow, public ?ReadingNeeds $needs = null)
    {
    }
}
