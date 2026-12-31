<?php

declare(strict_types=1);

namespace App\Application\Shared;

use App\Domain\NotAllowed;

/** What is answered when a kit was changed since it was read: read it again first. */
final readonly class KitChanged
{
    public static function error(): NotAllowed
    {
        return new NotAllowed('KIT_CHANGED', 'The kit was changed since it was read: read it again, then change it.');
    }
}
