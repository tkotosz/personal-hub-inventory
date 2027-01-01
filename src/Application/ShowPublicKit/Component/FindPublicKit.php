<?php

declare(strict_types=1);

namespace App\Application\ShowPublicKit\Component;

use App\Application\ShowPublicKit\Data\PublicKitQuery;
use App\Domain\InvalidInput;
use App\Domain\KitSlug;
use App\Domain\NotFound;
use App\Domain\PublicKit;
use App\Domain\PublicKits;

/**
 * The copy at the address, or none. Anyone can ask for anything: what no address can be never reaches the store. That
 * can be down: that throws.
 */
final readonly class FindPublicKit
{
    public function __construct(private PublicKits $kits)
    {
    }

    public function __invoke(PublicKitQuery $query): PublicKit|NotFound
    {
        $slug = KitSlug::from($query->slug);
        $kit = $slug instanceof InvalidInput ? null : $this->kits->at($slug->asString());

        return $kit ?? new NotFound($query->slug, 'No such kit');
    }
}
