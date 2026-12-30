<?php

declare(strict_types=1);

namespace App\Domain;

use function Safe\preg_replace;

/**
 * Whether two names mean one shop. A courier names the sender's company ("Northwind Sports Kft.
 * (Northwind)"), the shop's own mail its brand ("Northwind"): one holding the other, spaces,
 * case, accents and signs ignored, is the same shop.
 */
final readonly class ShopName
{
    private const int SHORTEST = 3;

    public static function same(string $one, string $other): bool
    {
        $one = self::key($one);
        $other = self::key($other);
        if ($one === $other) {
            return $one !== '';
        }

        return min(mb_strlen($one), mb_strlen($other)) >= self::SHORTEST
            && (str_contains($one, $other) || str_contains($other, $one));
    }

    private static function key(string $name): string
    {
        return preg_replace('/[^\p{L}\p{N}]+/u', '', Words::fold($name));
    }
}
