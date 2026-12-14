<?php

declare(strict_types=1);

namespace App\Domain;

/** What the owner calls an item ("Frame bag", "Dishwasher"): 1 to 200 characters, not only spaces; kept trimmed. */
final readonly class ItemName
{
    public const int MAX = 200;

    private function __construct(private string $text)
    {
    }

    public static function from(string $text): self|InvalidInput
    {
        $text = trim($text);

        return $text === '' || mb_strlen($text) > self::MAX
            ? new InvalidInput('INVALID_NAME', ['input', 'name'], 'A name is 1 to 200 characters, not only spaces.')
            : new self($text);
    }

    public function asString(): string
    {
        return $this->text;
    }
}
