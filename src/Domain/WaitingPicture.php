<?php

declare(strict_types=1);

namespace App\Domain;

/** A picture of the owner's site that is still to be made, of a file of personal-hub's files service. */
final readonly class WaitingPicture
{
    public function __construct(public string $name, public string $fileId)
    {
    }
}
