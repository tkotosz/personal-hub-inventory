<?php

declare(strict_types=1);

namespace App\Application\RemoveItemEntry;

use App\Application\RemoveItemEntry\Component\TakeOutEntry;
use App\Application\RemoveItemEntry\Data\EntryRemoval;
use App\Application\RemoveItemEntry\Data\RemovedEntry;
use App\Domain\NotFound;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: an entry taken out of an item's timeline. */
final readonly class RemoveItemEntry
{
    /** @return Pipeline<EntryRemoval, RemovedEntry, NotFound|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(EntryRemoval::class, 'Remove item entry')
            ->pipe(TakeOutEntry::class);
    }
}
