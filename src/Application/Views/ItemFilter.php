<?php

declare(strict_types=1);

namespace App\Application\Views;

/**
 * Which items a list shows: of a category (by id), in use or gone, at a location (case and accents
 * ignored), holding every word of a query (in its name, brand, model, details, serial number,
 * purchase, category, location, notes, link titles, file names).
 */
final readonly class ItemFilter
{
    public function __construct(
        public ?string $categoryId = null,
        public ItemStatusFilter $status = ItemStatusFilter::InUse,
        public ?string $location = null,
        public ?string $query = null,
    ) {
    }
}
