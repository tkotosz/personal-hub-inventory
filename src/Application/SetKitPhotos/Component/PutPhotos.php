<?php

declare(strict_types=1);

namespace App\Application\SetKitPhotos\Component;

use App\Application\SetKitPhotos\Data\KitPhotosChange;
use App\Application\Shared\KitChanged;
use App\Application\Shared\KitFields;
use App\Application\Shared\OwnerClock;
use App\Domain\InvalidInput;
use App\Domain\Kit;
use App\Domain\Kits;
use App\Domain\NotAllowed;
use App\Domain\NotFound;

/** The photos read, the kit kept with them (`updated`). The store can be down: that throws. */
final readonly class PutPhotos
{
    public function __construct(private Kits $kits, private KitFields $fields, private OwnerClock $clock)
    {
    }

    public function __invoke(KitPhotosChange $change): Kit|InvalidInput|NotFound|NotAllowed
    {
        $kit = $this->kits->kit($change->kitId);
        if ($kit === null) {
            return new NotFound($change->kitId, 'No such kit');
        }
        if ($kit->version !== $change->version) {
            return KitChanged::error();
        }
        $photos = $this->fields->photos($change->photos, ['photos']);
        if ($photos instanceof InvalidInput) {
            return $photos;
        }
        $content = $kit->content->withPhotos($photos);
        if ($content instanceof InvalidInput) {
            // here they are no part of an input
            return new InvalidInput($content->code, array_slice($content->path, 1), $content->message);
        }
        $changed = $kit->changed($content, $this->clock->now());

        return $this->kits->save($changed) ? $changed : KitChanged::error();
    }
}
