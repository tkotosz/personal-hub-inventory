<?php

declare(strict_types=1);

namespace App\Application\Views;

/** What ends on a deadline: the warranty, or the window to send it back. */
enum DeadlineKind: string
{
    case Warranty = 'WARRANTY';
    case Return = 'RETURN';
}
