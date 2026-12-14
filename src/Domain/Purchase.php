<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/**
 * One order: often several items on one invoice, with shipping on top. Its items point to it;
 * its files (the invoice) are theirs too. Deleting it keeps its items, which lose the link.
 */
final readonly class Purchase
{
    public function __construct(
        public string $id,
        public PurchaseFacts $facts,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {
    }

    public function changed(PurchaseFacts $facts, DateTimeImmutable $at): self
    {
        return new self($this->id, $facts, $this->createdAt, $at);
    }

    public function touched(DateTimeImmutable $at): self
    {
        return new self($this->id, $this->facts, $this->createdAt, $at);
    }
}
