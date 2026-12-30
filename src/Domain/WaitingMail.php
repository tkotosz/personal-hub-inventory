<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/**
 * A mail waiting to be read. Its text is kept only until then. `attempts`: how often reading it gave
 * nothing usable; `nextTryAt`: not before this moment.
 */
final readonly class WaitingMail
{
    public const int MAX_TEXT = 20000;
    public const int MAX_ATTEMPTS = 3;

    /** @param list<string> $attachments their file names */
    public function __construct(
        public string $id,
        public string $sender,
        public string $address,
        public string $subject,
        public string $text,
        public array $attachments,
        public DateTimeImmutable $receivedAt,
        public int $attempts,
        public DateTimeImmutable $nextTryAt,
    ) {
    }

    /** Tried in vain: again later, each time after a longer pause; null when it was the last time. */
    public function later(DateTimeImmutable $now): ?self
    {
        $attempts = $this->attempts + 1;

        return $attempts >= self::MAX_ATTEMPTS ? null : new self(
            $this->id,
            $this->sender,
            $this->address,
            $this->subject,
            $this->text,
            $this->attachments,
            $this->receivedAt,
            $attempts,
            $now->modify('+' . $attempts * 10 . ' minutes'),
        );
    }
}
