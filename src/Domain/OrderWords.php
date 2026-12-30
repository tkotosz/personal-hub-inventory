<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Whether a mail may be about an order at all: it holds a word an order's or a parcel's mail has, in
 * Hungarian, English or German. Only such a mail is given to the reader; every other one stays in
 * the hub. Words are matched as parts, without accents ("megrendelésed", "rendelésszám").
 */
final readonly class OrderWords
{
    private const array WORDS = [
        'rendeles', 'megrendel', 'csomag', 'kuldemeny', 'kezbesit', 'kiszallit', 'futar', 'vasarlas',
        'order', 'parcel', 'shipment', 'shipped', 'shipping', 'dispatch', 'delivery', 'delivered', 'tracking',
        'bestellung', 'sendung', 'lieferung', 'paket',
    ];

    public static function areIn(string $subject, string $text): bool
    {
        $words = Words::fold($subject . ' ' . $text);
        foreach (self::WORDS as $word) {
            if (str_contains($words, $word)) {
                return true;
            }
        }

        return false;
    }
}
