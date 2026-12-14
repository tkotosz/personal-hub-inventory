<?php

declare(strict_types=1);

namespace App\Application\DeleteCategory\Data;

/** The command: the category to delete. */
final readonly class CategoryDeletion
{
    public function __construct(
        public string $id,
    ) {
    }
}
