<?php

declare(strict_types=1);

namespace App\Application\TakeKitOffSite\Component;

use App\Application\TakeKitOffSite\Data\KitToHide;
use App\Domain\Kit;
use App\Domain\Kits;
use App\Domain\NotFound;
use App\Domain\SiteKits;

/** The kit taken off; one that is not on the site stays off. The store can be down: that throws. */
final readonly class TakeOff
{
    public function __construct(private Kits $kits, private SiteKits $pages)
    {
    }

    public function __invoke(KitToHide $command): Kit|NotFound
    {
        $kit = $this->kits->kit($command->kitId);
        if ($kit === null) {
            return new NotFound($command->kitId, 'No such kit');
        }
        if (isset($this->pages->pages()[$kit->id])) {
            $this->pages->takeOff($kit->id);
        }

        return $kit;
    }
}
