<?php

declare(strict_types=1);

namespace App\Application\ReceiveOrderMail\Component;

use App\Application\ReceiveOrderMail\Data\GivenMail;
use App\Application\ReceiveOrderMail\Data\MailTaken;
use App\Application\Shared\OwnerClock;
use App\Domain\InvalidInput;
use App\Domain\Orders;
use App\Domain\OrderWords;
use App\Domain\WaitingMail;
use DateMalformedStringException;
use Safe\DateTimeImmutable;

/**
 * The mail kept to be read when it holds a word of an order's mail; any other one is not kept at
 * all, not even that it came. The store can be down: that throws.
 */
final readonly class TakeMail
{
    public function __construct(private Orders $orders, private OwnerClock $clock)
    {
    }

    public function __invoke(GivenMail $mail): MailTaken|InvalidInput
    {
        $id = trim($mail->id);
        if ($id === '' || mb_strlen($id) > 200) {
            return new InvalidInput('INVALID_ID', ['input', 'messageId'], 'The mail\'s id in the mailbox is needed.');
        }
        try {
            $receivedAt = new DateTimeImmutable($mail->receivedAt === '' ? 'no time' : $mail->receivedAt);
        } catch (DateMalformedStringException) {
            return new InvalidInput('INVALID_TIME', ['input', 'receivedAt'], 'When it came is an ISO 8601 time.');
        }
        if (!OrderWords::areIn($mail->subject, $mail->text)) {
            return MailTaken::Ignored;
        }
        $added = $this->orders->addMail(new WaitingMail(
            $id,
            mb_substr($mail->sender, 0, 200),
            mb_substr($mail->address, 0, 200),
            mb_substr($mail->subject, 0, 500),
            mb_substr($mail->text, 0, WaitingMail::MAX_TEXT),
            array_slice($mail->attachments, 0, 20),
            $receivedAt,
            0,
            $this->clock->now(),
        ));

        return $added ? MailTaken::Waiting : MailTaken::Known;
    }
}
