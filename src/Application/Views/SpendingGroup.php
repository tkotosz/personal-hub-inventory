<?php

declare(strict_types=1);

namespace App\Application\Views;

use App\Domain\Category;
use App\Domain\Money;

/**
 * What went on one category or one year: the totals, one per currency (never converted), and
 * how many items. A null category or year: items without one.
 */
final readonly class SpendingGroup
{
    /** @param list<Money> $totals */
    public function __construct(
        public ?Category $category,
        public ?int $year,
        public array $totals,
        public int $itemCount,
    ) {
    }
}
