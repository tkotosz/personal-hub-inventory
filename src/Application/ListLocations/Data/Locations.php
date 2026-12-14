<?php

declare(strict_types=1);

namespace App\Application\ListLocations\Data;

use App\Application\Views\LocationCount;

/** The result: the locations, the most used first. */
final readonly class Locations
{
    /** @param list<LocationCount> $locations */
    public function __construct(
        public array $locations,
    ) {
    }
}
