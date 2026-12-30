<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Domain\MailReader;
use App\Domain\NotAnOrder;
use App\Domain\OrderMailFacts;
use App\Domain\ReadingFailed;
use App\Domain\WaitingMail;

/** A mail reader that says what the test told it a mail says (by the mail's id); any other is no order. */
final class ToldMailReader implements MailReader
{
    /** @var array<string, OrderMailFacts|NotAnOrder|ReadingFailed> */
    public array $says = [];

    /** what it answers whatever the mail (null: what it was told) */
    public ?ReadingFailed $always = null;

    /** @var list<string> the ids of the mails it was given */
    public array $given = [];

    /** @var list<string> the shops named with the last mail */
    public array $shops = [];

    public function read(WaitingMail $mail, array $shops, array $categories): OrderMailFacts|NotAnOrder|ReadingFailed
    {
        $this->given[] = $mail->id;
        $this->shops = $shops;

        return $this->always ?? $this->says[$mail->id] ?? new NotAnOrder();
    }
}
