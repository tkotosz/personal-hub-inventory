<?php

declare(strict_types=1);

namespace App\Application\Views;

use App\Domain\Category;
use App\Domain\Entry;
use App\Domain\Item;
use App\Domain\Purchase;
use App\Domain\PurchaseFile;
use DateTimeImmutable;

/**
 * An item with everything its page shows: its category, its purchase and the purchase's files,
 * its entries (newest first), its picture (its first photo), and when its next
 * reminder goes out.
 */
final readonly class ItemView
{
    /**
     * @param list<Entry> $entries
     * @param list<PurchaseFile> $purchaseFiles
     */
    public function __construct(
        public Item $item,
        public ?Category $category,
        public ?Purchase $purchase,
        public array $entries,
        public array $purchaseFiles,
        public ?Entry $picture,
        public ?DateTimeImmutable $nextReminderAt,
    ) {
    }
}
