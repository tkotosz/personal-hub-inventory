<?php

declare(strict_types=1);

namespace App\Application\Views;

use App\Domain\KitLine;
use App\Domain\Weight;

/** A thing in a kit: the item it is, what one of it weighs here, and whether it is taken (a gone item is not). */
final readonly class KitLineView
{
    public ?Weight $weight;
    public bool $isTaken;

    public function __construct(public KitLine $line, public ?ItemView $item)
    {
        $this->weight = $line->weightWith($item?->item);
        $this->isTaken = $line->isTakenWith($item?->item);
    }
}
