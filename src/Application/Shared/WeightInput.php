<?php

declare(strict_types=1);

namespace App\Application\Shared;

/** A weight as given: whole grams, and where they are from (`SCALE`, `MAKER`). */
final readonly class WeightInput
{
    public function __construct(public int $grams, public string $from)
    {
    }
}
