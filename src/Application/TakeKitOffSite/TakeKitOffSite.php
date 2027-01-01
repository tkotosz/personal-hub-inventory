<?php

declare(strict_types=1);

namespace App\Application\TakeKitOffSite;

use App\Application\TakeKitOffSite\Component\TakeOff;
use App\Application\TakeKitOffSite\Data\KitToHide;
use App\Domain\Kit;
use App\Domain\NotFound;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a kit is gone from the owner's site at once, with its pictures. */
final readonly class TakeKitOffSite
{
    /** @return Pipeline<KitToHide, Kit, NotFound|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(KitToHide::class, 'Take kit off site')
            ->pipe(TakeOff::class);
    }
}
