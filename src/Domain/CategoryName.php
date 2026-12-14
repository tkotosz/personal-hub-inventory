<?php

declare(strict_types=1);

namespace App\Domain;

use function Safe\preg_replace;

/** A category's name ("Bikepacking", "Kitchen"): 1 to 60 characters, not only spaces; matched ignoring case and accents. */
final readonly class CategoryName
{
    public const int MAX = 60;

    private function __construct(private string $text)
    {
    }

    /** @param list<string> $path */
    public static function from(string $text, array $path = ['input', 'name']): self|InvalidInput
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text));

        return $text === '' || mb_strlen($text) > self::MAX
            ? new InvalidInput('INVALID_CATEGORY', $path, 'A category is 1 to 60 characters, not only spaces.')
            : new self($text);
    }

    public function asString(): string
    {
        return $this->text;
    }

    /** What names it whatever the spelling: folded (case and accents ignored). */
    public function key(): string
    {
        return Words::fold($this->text);
    }
}
