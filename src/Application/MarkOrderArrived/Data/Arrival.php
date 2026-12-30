<?php

declare(strict_types=1);

namespace App\Application\MarkOrderArrived\Data;

/** The command: the order, and the day it arrived (null: today). */
final readonly class Arrival
{
    public function __construct(
        public string $id,
        public ?string $on = null,
    ) {
    }
}
