<?php

declare(strict_types=1);

namespace App\Application\ListLocations\Component;

use App\Application\ListLocations\Data\Locations;
use App\Application\ListLocations\Data\LocationsQuery;
use App\Application\Views\InventoryViews;

/** The locations of the items in use, the most used first. The store can be down: that throws. */
final readonly class CountLocations
{
    public function __construct(private InventoryViews $views)
    {
    }

    public function __invoke(LocationsQuery $query): Locations
    {
        return new Locations($this->views->locations());
    }
}
