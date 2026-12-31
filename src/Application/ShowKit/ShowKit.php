<?php

declare(strict_types=1);

namespace App\Application\ShowKit;

use App\Application\ShowKit\Component\FindKit;
use App\Application\ShowKit\Data\KitQuery;
use App\Application\Views\KitView;
use App\Domain\NotFound;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case that only reads: a kit with its things and what they weigh. */
final readonly class ShowKit
{
    /** @return Pipeline<KitQuery, KitView, NotFound|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(KitQuery::class, 'Show kit')
            ->pipe(FindKit::class);
    }
}
