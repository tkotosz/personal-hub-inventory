<?php

declare(strict_types=1);

namespace App\Application\ListPublicKits\Data;

use App\Domain\PublicKit;

/** The kits on the site, in their order. */
final readonly class PublicKitList
{
    /** @param list<PublicKit> $kits */
    public function __construct(public array $kits)
    {
    }
}
