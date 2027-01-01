<?php

declare(strict_types=1);

namespace App\Domain;

use function Safe\preg_match;
use function Safe\preg_replace;

/** What a kit is called in its address on the owner's site: `weekend-by-bike`. */
final readonly class KitSlug
{
    private const int LONGEST = 80;
    /** Room for a hyphen and a number. */
    private const int LONGEST_NAME = 74;
    /** The letters Words::fold leaves, as they are not a plain one with an accent. */
    private const array PLAIN = ['æ' => 'ae', 'đ' => 'd', 'ð' => 'd', 'ħ' => 'h', 'ı' => 'i', 'ł' => 'l', 'ø' => 'o',
        'œ' => 'oe', 'ß' => 'ss', 'þ' => 'th', 'ŧ' => 't'];

    private function __construct(private string $slug)
    {
    }

    public static function from(string $slug): self|InvalidInput
    {
        return strlen($slug) <= self::LONGEST && preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/D', $slug) === 1
            ? new self($slug)
            : new InvalidInput(
                'INVALID_SLUG',
                ['input', 'slug'],
                'An address has small letters, digits and single hyphens between them, at most 80.',
            );
    }

    /** A kit's name in plain letters. */
    public static function suggested(string $name): self
    {
        // an apostrophe does not end a word
        $plain = strtr(str_replace(["'", '’'], '', Words::fold($name)), self::PLAIN);
        $slug = self::cut(trim(preg_replace('/[^a-z0-9]+/', '-', $plain), '-'), self::LONGEST_NAME);

        return new self($slug === '' ? 'kit' : $slug);
    }

    /** Another one like it, for when it is another's: `weekend-by-bike-2`. */
    public function numbered(int $number): self
    {
        return new self(self::cut($this->slug, self::LONGEST_NAME) . "-$number");
    }

    public function asString(): string
    {
        return $this->slug;
    }

    private static function cut(string $slug, int $longest): string
    {
        return rtrim(substr($slug, 0, $longest), '-');
    }
}
