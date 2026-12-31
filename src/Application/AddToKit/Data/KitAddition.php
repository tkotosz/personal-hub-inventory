<?php

declare(strict_types=1);

namespace App\Application\AddToKit\Data;

use App\Application\Shared\KitLineInput;

/** The command: one thing for a kit, and the name of the group it goes into (a new one when there is none). */
final readonly class KitAddition
{
    public function __construct(public string $kitId, public string $group, public KitLineInput $line)
    {
    }
}
