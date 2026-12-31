<?php

declare(strict_types=1);

namespace App\Domain;

/** A few sentences given for a field, line breaks allowed: trimmed, blank is none, at most a field's length. */
final readonly class Text
{
    /**
     * The text, null when blank, or why it is none.
     *
     * @param non-empty-list<string> $path
     */
    public static function optional(?string $text, array $path, int $max): string|InvalidInput|null
    {
        $text = trim($text ?? '');
        if ($text === '') {
            return null;
        }
        $field = $path[count($path) - 1];

        return mb_strlen($text) > $max
            ? new InvalidInput('INVALID_TEXT', $path, "$field is at most $max characters.")
            : $text;
    }
}
