<?php

declare(strict_types=1);

namespace App\Application\CreateCategory\Data;

/** The command: the new category's name. */
final readonly class NewCategory
{
    public function __construct(
        public string $name,
    ) {
    }
}
