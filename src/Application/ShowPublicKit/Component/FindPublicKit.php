<?php

declare(strict_types=1);

namespace App\Application\ShowPublicKit\Component;

use App\Application\ShowPublicKit\Data\PublicKitQuery;
use App\Domain\NotFound;
use App\Domain\PublicKit;
use App\Domain\PublicKits;

/** The copy at the address, or none. The store can be down: that throws. */
final readonly class FindPublicKit
{
    public function __construct(private PublicKits $kits)
    {
    }

    public function __invoke(PublicKitQuery $query): PublicKit|NotFound
    {
        return $this->kits->at($query->slug) ?? new NotFound($query->slug, 'No such kit');
    }
}
