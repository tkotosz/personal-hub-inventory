<?php

declare(strict_types=1);

namespace App\Application\Views;

use App\Domain\Purchase;
use App\Domain\PurchaseFile;

/** A purchase with its files (oldest first) and its items (not deleted; in use and gone). */
final readonly class PurchaseView
{
    /**
     * @param list<PurchaseFile> $files
     * @param list<ItemView> $items
     */
    public function __construct(public Purchase $purchase, public array $files, public array $items)
    {
    }
}
