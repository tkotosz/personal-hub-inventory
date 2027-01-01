<?php

declare(strict_types=1);

namespace App\Application\ChooseSitePhoto\Data;

/** The command: the item, and the entry that is the photo visitors see of it (null: none). */
final readonly class SitePhotoChoice
{
    public function __construct(public string $itemId, public ?string $entryId)
    {
    }
}
