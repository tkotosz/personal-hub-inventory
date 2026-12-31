<?php

declare(strict_types=1);

namespace App\Application\Views;

use App\Domain\KitBag;
use App\Domain\KitSum;

/** A bag of a kit, the item it is, and what is in it weighs (without the bag). */
final readonly class KitBagView
{
    /** @param non-empty-list<KitSum> $sums one for each variant */
    public function __construct(public KitBag $bag, public ?ItemView $item, public array $sums)
    {
    }
}
