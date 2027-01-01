<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Domain\Inventory;
use App\Domain\Kits;
use App\Domain\PublicKits;
use App\Domain\SiteKits;
use App\Domain\SitePictures;

/** The stores the owner's site is made of, all in memory or all in one database. */
final readonly class SiteStores
{
    public function __construct(
        public Inventory $inventory,
        public Kits $kits,
        public SiteKits&SitePictures $site,
        public PublicKits $public,
    ) {
    }
}
