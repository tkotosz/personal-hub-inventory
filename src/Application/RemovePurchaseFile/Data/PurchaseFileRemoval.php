<?php

declare(strict_types=1);

namespace App\Application\RemovePurchaseFile\Data;

/** The command: the purchase's file to take off. */
final readonly class PurchaseFileRemoval
{
    public function __construct(
        public string $id,
    ) {
    }
}
