<?php

declare(strict_types=1);

namespace App\Application\ListKits\Data;

use App\Application\Views\KitView;

/** The kits, by name. */
final readonly class KitList
{
    /** @param list<KitView> $kits */
    public function __construct(public array $kits)
    {
    }
}
