<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * One line of free text given for a field (a brand, a location, a shop): trimmed, blank is none,
 * no line breaks, at most a field's length.
 */
final readonly class Line
{
    /**
     * The line, null when blank, or why it is none.
     *
     * @param non-empty-string $field
     */
    public static function optional(?string $text, string $field, int $max = 200): string|InvalidInput|null
    {
        $text = trim($text ?? '');
        if ($text === '') {
            return null;
        }
        if (mb_strlen($text) > $max || str_contains($text, "\n") || str_contains($text, "\r")) {
            return new InvalidInput(
                'INVALID_TEXT',
                ['input', $field],
                "$field is one line of at most $max characters.",
            );
        }

        return $text;
    }
}
