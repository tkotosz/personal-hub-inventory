<?php

declare(strict_types=1);

namespace App\Application\AddItemEntry;

use App\Application\AddItemEntry\Component\KeepEntry;
use App\Application\AddItemEntry\Data\AddedEntry;
use App\Application\AddItemEntry\Data\NewEntry;
use App\Domain\InvalidInput;
use App\Domain\NotFound;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a note, a link or a file added to an item's timeline. */
final readonly class AddItemEntry
{
    /** @return Pipeline<NewEntry, AddedEntry, InvalidInput|NotFound|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(NewEntry::class, 'Add item entry')
            ->pipe(KeepEntry::class);
    }
}
