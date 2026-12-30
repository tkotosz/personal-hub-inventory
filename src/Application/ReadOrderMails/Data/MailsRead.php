<?php

declare(strict_types=1);

namespace App\Application\ReadOrderMails\Data;

use App\Domain\ReadingFailed;

/** The result: how many mails were read, and why the round stopped early (null: it did not). */
final readonly class MailsRead
{
    public function __construct(
        public int $count,
        public ?ReadingFailed $stopped,
    ) {
    }
}
