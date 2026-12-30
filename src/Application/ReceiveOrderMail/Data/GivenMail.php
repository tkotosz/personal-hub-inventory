<?php

declare(strict_types=1);

namespace App\Application\ReceiveOrderMail\Data;

/** The command: a mail as the mail service gives it, by its id in the mailbox. */
final readonly class GivenMail
{
    /** @param list<string> $attachments their file names */
    public function __construct(
        public string $id,
        public string $sender,
        public string $address,
        public string $subject,
        public string $text,
        public array $attachments,
        public string $receivedAt,
    ) {
    }
}
