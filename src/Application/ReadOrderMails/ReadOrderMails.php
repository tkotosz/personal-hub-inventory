<?php

declare(strict_types=1);

namespace App\Application\ReadOrderMails;

use App\Application\ReadOrderMails\Component\ReadWaitingMails;
use App\Application\ReadOrderMails\Component\TellWhenStopped;
use App\Application\ReadOrderMails\Data\MailsRead;
use App\Application\ReadOrderMails\Data\ReadingRound;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case behind the worker's minute: the mails waiting are read, their orders kept, and the
 * owner told when they cannot be read. */
final readonly class ReadOrderMails
{
    /** @return Pipeline<ReadingRound, MailsRead, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ReadingRound::class, 'Read order mails')
            ->pipe(ReadWaitingMails::class)
            ->pipe(TellWhenStopped::class);
    }
}
