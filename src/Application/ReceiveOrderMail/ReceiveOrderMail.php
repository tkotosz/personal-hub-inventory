<?php

declare(strict_types=1);

namespace App\Application\ReceiveOrderMail;

use App\Application\ReceiveOrderMail\Component\TakeMail;
use App\Application\ReceiveOrderMail\Data\GivenMail;
use App\Application\ReceiveOrderMail\Data\MailTaken;
use App\Domain\InvalidInput;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a mail of the owner given to be read, when it may be about an order. The worker reads it. */
final readonly class ReceiveOrderMail
{
    /** @return Pipeline<GivenMail, MailTaken, InvalidInput|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(GivenMail::class, 'Receive order mail')
            ->pipe(TakeMail::class);
    }
}
