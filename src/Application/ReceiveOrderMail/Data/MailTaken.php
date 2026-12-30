<?php

declare(strict_types=1);

namespace App\Application\ReceiveOrderMail\Data;

/** The result: the mail waits to be read, is not about an order, or was given before. */
enum MailTaken: string
{
    case Waiting = 'WAITING';
    case Ignored = 'IGNORED';
    case Known = 'KNOWN';
}
