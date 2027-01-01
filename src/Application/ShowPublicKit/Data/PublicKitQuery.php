<?php

declare(strict_types=1);

namespace App\Application\ShowPublicKit\Data;

/** The query: the kit an address leads to. */
final readonly class PublicKitQuery
{
    public function __construct(public string $slug)
    {
    }
}
