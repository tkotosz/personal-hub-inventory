<?php

declare(strict_types=1);

namespace App\Application\Views;

use App\Domain\Kit;
use App\Domain\KitSum;

/** A kit with everything its page shows: the items it points to, its groups and bags, and what each weighs. */
final readonly class KitView
{
    /**
     * @param non-empty-list<KitSum> $sums one for each variant
     * @param list<KitGroupView> $groups
     * @param list<KitBagView> $bags
     */
    public function __construct(
        public Kit $kit,
        public ?ItemView $describes,
        public array $sums,
        public array $groups,
        public array $bags,
    ) {
    }
}
