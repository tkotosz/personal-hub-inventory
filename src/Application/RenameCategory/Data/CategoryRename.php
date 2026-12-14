<?php

declare(strict_types=1);

namespace App\Application\RenameCategory\Data;

/** The command: the category and its new name. */
final readonly class CategoryRename
{
    public function __construct(
        public string $id,
        public string $name,
    ) {
    }
}
