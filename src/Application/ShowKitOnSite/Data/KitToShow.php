<?php

declare(strict_types=1);

namespace App\Application\ShowKitOnSite\Data;

/** The command: a kit to put on the owner's site; without a slug the one it has or had, else one from its name. */
final readonly class KitToShow
{
    public function __construct(public string $kitId, public ?string $slug = null)
    {
    }
}
