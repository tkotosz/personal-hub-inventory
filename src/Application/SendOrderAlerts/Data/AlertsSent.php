<?php

declare(strict_types=1);

namespace App\Application\SendOrderAlerts\Data;

/** The result: how many notifications went out. */
final readonly class AlertsSent
{
    public function __construct(
        public int $count,
    ) {
    }
}
