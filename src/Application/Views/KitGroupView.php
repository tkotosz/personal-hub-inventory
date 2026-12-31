<?php

declare(strict_types=1);

namespace App\Application\Views;

use App\Domain\KitSum;

/** A group of a kit's things, and what they weigh. */
final readonly class KitGroupView
{
    /**
     * @param non-empty-list<KitSum> $sums one for each variant
     * @param list<KitLineView> $lines
     */
    public function __construct(public string $name, public array $sums, public array $lines)
    {
    }
}
