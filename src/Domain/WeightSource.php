<?php

declare(strict_types=1);

namespace App\Domain;

/** Where a weight is from: the owner's own scale, or what the maker says. */
enum WeightSource: string
{
    case Scale = 'SCALE';
    case Maker = 'MAKER';
}
