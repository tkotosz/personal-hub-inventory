<?php

declare(strict_types=1);

namespace App\Application\MarkItemInUse\Data;

/** The command: the gone item that is in use again. */
final readonly class BackInUse
{
    public function __construct(public string $id)
    {
    }
}
