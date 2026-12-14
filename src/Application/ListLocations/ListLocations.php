<?php

declare(strict_types=1);

namespace App\Application\ListLocations;

use App\Application\ListLocations\Component\CountLocations;
use App\Application\ListLocations\Data\Locations;
use App\Application\ListLocations\Data\LocationsQuery;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case that only reads: the locations already used, for suggestions. */
final readonly class ListLocations
{
    /** @return Pipeline<LocationsQuery, Locations, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(LocationsQuery::class, 'List locations')
            ->pipe(CountLocations::class);
    }
}
