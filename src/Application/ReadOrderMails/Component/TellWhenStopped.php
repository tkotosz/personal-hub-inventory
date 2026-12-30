<?php

declare(strict_types=1);

namespace App\Application\ReadOrderMails\Component;

use App\Application\ReadOrderMails\Data\MailsRead;
use App\Application\Shared\OwnerClock;
use App\Domain\Orders;
use App\Domain\ReadingStop;

/** Keeps since when the mails are not read, and tells the owner once (`ReadingStop`). The store can be down: that throws. */
final readonly class TellWhenStopped
{
    public function __construct(private Orders $orders, private OwnerClock $clock)
    {
    }

    public function __invoke(MailsRead $read): MailsRead
    {
        $kept = $this->orders->readingStop();
        if ($read->stopped === null) {
            if ($kept !== null) {
                $this->orders->readingGoesOn();
            }

            return $read;
        }
        $now = $this->clock->now();
        $stop = $kept ?? new ReadingStop($now);
        $tell = $stop->due($read->stopped, $this->orders->mailsWaiting(), $now);
        if ($tell !== null) {
            $this->orders->keepReadingStop($stop->told($tell), $tell);
        } elseif ($kept === null) {
            $this->orders->keepReadingStop($stop);
        }

        return $read;
    }
}
