<?php

declare(strict_types=1);

namespace App\Application\ListKits\Component;

use App\Application\ListKits\Data\KitList;
use App\Application\ListKits\Data\KitsQuery;
use App\Application\Views\KitViews;

/** The kits read, by name. The store can be down: that throws. */
final readonly class ReadKits
{
    public function __construct(private KitViews $views)
    {
    }

    public function __invoke(KitsQuery $query): KitList
    {
        return new KitList($this->views->kits($query->itemId));
    }
}
