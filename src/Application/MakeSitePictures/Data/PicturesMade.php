<?php

declare(strict_types=1);

namespace App\Application\MakeSitePictures\Data;

/** How many pictures a round made, and the files it could make none of. */
final readonly class PicturesMade
{
    /** @param list<string> $unreadable the files' ids */
    public function __construct(public int $count, public array $unreadable)
    {
    }
}
