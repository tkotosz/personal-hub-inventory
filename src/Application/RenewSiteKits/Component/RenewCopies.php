<?php

declare(strict_types=1);

namespace App\Application\RenewSiteKits\Component;

use App\Application\RenewSiteKits\Data\CopiesRenewed;
use App\Application\RenewSiteKits\Data\RenewRound;
use App\Domain\SiteKits;

/** The copies made anew. The store can be down: that throws. */
final readonly class RenewCopies
{
    public function __construct(private SiteKits $site)
    {
    }

    public function __invoke(RenewRound $round): CopiesRenewed
    {
        $this->site->renew();

        return new CopiesRenewed();
    }
}
