<?php

declare(strict_types=1);

namespace App\Domain;

/** What an entry of an item's timeline is. */
enum EntryKind: string
{
    case Note = 'NOTE';
    case Link = 'LINK';
    case File = 'FILE';
}
