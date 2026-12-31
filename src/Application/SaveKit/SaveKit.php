<?php

declare(strict_types=1);

namespace App\Application\SaveKit;

use App\Application\SaveKit\Component\KeepKit;
use App\Application\SaveKit\Data\KitWriting;
use App\Domain\InvalidInput;
use App\Domain\Kit;
use App\Domain\NotAllowed;
use App\Domain\NotFound;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a kit written whole, a new one or in place of the version it was read with. */
final readonly class SaveKit
{
    /** @return Pipeline<KitWriting, Kit, InvalidInput|NotFound|NotAllowed|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(KitWriting::class, 'Save kit')
            ->pipe(KeepKit::class);
    }
}
