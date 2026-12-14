<?php

declare(strict_types=1);

namespace App\Application\AddPurchaseFile\Data;

/** The command: a file the files service keeps, for a purchase, with its role (RECEIPT by default). */
final readonly class NewPurchaseFile
{
    public function __construct(
        public string $purchaseId,
        public ?string $fileId = null,
        public ?string $path = null,
        public ?string $name = null,
        public ?string $mediaType = null,
        public ?int $size = null,
        public ?string $role = null,
    ) {
    }
}
