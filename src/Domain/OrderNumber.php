<?php

declare(strict_types=1);

namespace App\Domain;

use function Safe\preg_replace;

/** Order and parcel numbers compared as people read them: case, spaces, dashes and a leading # ignored. */
final readonly class OrderNumber
{
    public static function same(string $one, string $other): bool
    {
        $key = self::key($one);

        return $key !== '' && $key === self::key($other);
    }

    public static function key(string $number): string
    {
        return mb_strtoupper(preg_replace('/[\s#\-]+/u', '', $number));
    }
}
