<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/**
 * A mail about an order, by its id in the owner's mailbox; its text is not kept. `settled`: the
 * order holds what it said, so it is announced as done with (it can leave the inbox).
 */
final readonly class OrderMail
{
    public function __construct(
        public string $id,
        public string $subject,
        public string $sender,
        public OrderMailKind $kind,
        public DateTimeImmutable $receivedAt,
        public bool $settled = false,
    ) {
    }

    public function asSettled(): self
    {
        return new self($this->id, $this->subject, $this->sender, $this->kind, $this->receivedAt, true);
    }
}
