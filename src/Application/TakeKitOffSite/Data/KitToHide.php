<?php

declare(strict_types=1);

namespace App\Application\TakeKitOffSite\Data;

/** The command: a kit to take off the owner's site. */
final readonly class KitToHide
{
    public function __construct(public string $kitId)
    {
    }
}
