<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * What the owner calls a kit, or a part of one that others point at by its name: a group
 * ("Sleeping"), a bag ("Front basket"), a variant ("Winter"). 1 to 100 characters on one line.
 */
final readonly class KitName
{
    public const int MAX = 100;

    /**
     * The name trimmed, or why it is none.
     *
     * @param list<string> $path
     */
    public static function from(string $text, array $path): string|InvalidInput
    {
        $text = trim($text);

        return $text === '' || mb_strlen($text) > self::MAX || str_contains($text, "\n") || str_contains($text, "\r")
            ? new InvalidInput('INVALID_NAME', $path, 'A name is one line of 1 to 100 characters.')
            : $text;
    }
}
