<?php

declare(strict_types=1);

namespace App\Application\ListPublicKits\Component;

use App\Application\ListPublicKits\Data\PublicKitList;
use App\Application\ListPublicKits\Data\PublicKitsQuery;
use App\Domain\PublicKits;

/** The copies read. The store can be down: that throws. */
final readonly class ReadPublicKits
{
    public function __construct(private PublicKits $kits)
    {
    }

    public function __invoke(PublicKitsQuery $query): PublicKitList
    {
        return new PublicKitList($this->kits->all());
    }
}
