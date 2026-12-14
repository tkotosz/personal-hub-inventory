<?php

declare(strict_types=1);

namespace App\Application\AnswerReindex\Component;

use App\Application\AnswerReindex\Data\ReindexAsked;
use App\Application\AnswerReindex\Data\Reindexed;
use App\Domain\Inventory;

/**
 * Every item's search document sent again, then `inventory.searchReindex.completed`, when the
 * reindex asks for inventory (or for every service). The store can be down: that throws.
 */
final readonly class ResendDocuments
{
    public function __construct(private Inventory $inventory)
    {
    }

    public function __invoke(ReindexAsked $asked): Reindexed
    {
        if ($asked->services !== null && !in_array('inventory', $asked->services, true)) {
            return new Reindexed(null);
        }

        return new Reindexed($this->inventory->reindex($asked->reindexId));
    }
}
