<?php

declare(strict_types=1);

namespace App\Application\SaveKit\Data;

use App\Application\Shared\KitInput;

/** The command: a kit whole. A new one has no id; for another its id, and the version it was read with. */
final readonly class KitWriting
{
    public function __construct(public KitInput $kit, public ?string $id = null, public ?int $version = null)
    {
    }
}
