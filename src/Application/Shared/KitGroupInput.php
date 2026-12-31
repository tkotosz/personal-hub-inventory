<?php

declare(strict_types=1);

namespace App\Application\Shared;

/** A group of a kit's things as given. */
final readonly class KitGroupInput
{
    /** @param list<KitLineInput> $lines */
    public function __construct(public string $name, public array $lines = [])
    {
    }
}
