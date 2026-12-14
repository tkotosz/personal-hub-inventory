<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** A file of a purchase (the invoice, usually a RECEIPT), shared by its items. */
final readonly class PurchaseFile
{
    public function __construct(
        public string $id,
        public string $purchaseId,
        public FileRef $file,
        public FileRole $role,
        public DateTimeImmutable $createdAt,
    ) {
    }
}
