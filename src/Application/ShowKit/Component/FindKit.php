<?php

declare(strict_types=1);

namespace App\Application\ShowKit\Component;

use App\Application\ShowKit\Data\KitQuery;
use App\Application\Views\KitView;
use App\Application\Views\KitViews;
use App\Domain\NotFound;

/** The kit, or none. The store can be down: that throws. */
final readonly class FindKit
{
    public function __construct(private KitViews $views)
    {
    }

    public function __invoke(KitQuery $query): KitView|NotFound
    {
        return $this->views->kit($query->id) ?? new NotFound($query->id, 'No such kit');
    }
}
