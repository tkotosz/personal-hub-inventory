<?php

declare(strict_types=1);

namespace App\Application\AddToKit;

use App\Application\AddToKit\Component\AddLine;
use App\Application\AddToKit\Data\KitAddition;
use App\Domain\InvalidInput;
use App\Domain\Kit;
use App\Domain\NotAllowed;
use App\Domain\NotFound;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: one more thing in a kit, the rest as it is. */
final readonly class AddToKit
{
    /** @return Pipeline<KitAddition, Kit, InvalidInput|NotFound|NotAllowed|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(KitAddition::class, 'Add to kit')
            ->pipe(AddLine::class);
    }
}
