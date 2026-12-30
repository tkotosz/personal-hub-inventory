<?php

declare(strict_types=1);

namespace App\Domain;

/** What only the owner can give for the mails to be read again: waiting does not help. */
enum ReadingNeeds: string
{
    /** the credit is used up, or a spending limit is reached */
    case Credit = 'credit';
    /** none was given to the service, or it was refused */
    case Key = 'key';
}
