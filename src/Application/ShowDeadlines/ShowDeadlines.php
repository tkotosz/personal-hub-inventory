<?php

declare(strict_types=1);

namespace App\Application\ShowDeadlines;

use App\Application\ShowDeadlines\Component\ReadDeadlines;
use App\Application\ShowDeadlines\Data\Deadlines;
use App\Application\ShowDeadlines\Data\DeadlinesQuery;
use App\Domain\InvalidInput;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case that only reads: warranties running out and return windows closing, the soonest first. */
final readonly class ShowDeadlines
{
    /** @return Pipeline<DeadlinesQuery, Deadlines, InvalidInput|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(DeadlinesQuery::class, 'Show deadlines')
            ->pipe(ReadDeadlines::class);
    }
}
