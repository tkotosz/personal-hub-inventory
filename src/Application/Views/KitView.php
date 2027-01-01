<?php

declare(strict_types=1);

namespace App\Application\Views;

use App\Domain\Kit;
use App\Domain\KitSum;
use App\Domain\SitePage;

/**
 * A kit with everything its page shows: the items it points to, its groups and bags, what each weighs, and where it is
 * on the owner's site (null: it is not), or what its address there would be called; and the items visitors can read of
 * in it, though another line or kit says they are private.
 */
final readonly class KitView
{
    /**
     * @param non-empty-list<KitSum> $sums one for each variant
     * @param list<KitGroupView> $groups
     * @param list<KitBagView> $bags
     * @param list<ItemView> $privateElsewhere
     */
    public function __construct(
        public Kit $kit,
        public ?ItemView $describes,
        public array $sums,
        public array $groups,
        public array $bags,
        public ?SitePage $site,
        public string $siteSlug,
        public array $privateElsewhere,
    ) {
    }
}
