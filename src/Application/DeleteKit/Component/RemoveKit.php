<?php

declare(strict_types=1);

namespace App\Application\DeleteKit\Component;

use App\Application\DeleteKit\Data\KitDeletion;
use App\Domain\Kit;
use App\Domain\Kits;
use App\Domain\NotFound;

/** The kit removed and announced (`deleted`). The store can be down: that throws. */
final readonly class RemoveKit
{
    public function __construct(private Kits $kits)
    {
    }

    public function __invoke(KitDeletion $deletion): Kit|NotFound
    {
        $kit = $this->kits->kit($deletion->id);
        if ($kit === null) {
            return new NotFound($deletion->id, 'No such kit');
        }
        $this->kits->delete($kit);

        return $kit;
    }
}
