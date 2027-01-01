<?php

declare(strict_types=1);

namespace App\Domain;

/** A kit as visitors of the owner's site get it. */
final readonly class PublicKit
{
    /** @param array<array-key, mixed> $content as `KitCopies` made it, each `picture` with its size, or null */
    private function __construct(public string $slug, public array $content)
    {
    }

    /**
     * A copy with the pictures that are made: a thing without one has none, and a photo is left out until it is.
     *
     * @param array<array-key, mixed> $content
     * @param array<string, array{width: int, height: int}> $made their sizes, by name
     */
    public static function of(string $slug, array $content, array $made): self
    {
        $content = self::withPictures($content, $made);
        $photos = is_array($content['photos'] ?? null) ? $content['photos'] : [];
        $content['photos'] = array_values(array_filter(
            $photos,
            static fn (mixed $photo): bool => is_array($photo) && ($photo['picture'] ?? null) !== null,
        ));

        return new self($slug, $content);
    }

    /**
     * @param array<array-key, mixed> $content
     * @param array<string, array{width: int, height: int}> $made
     * @return array<array-key, mixed>
     */
    private static function withPictures(array $content, array $made): array
    {
        foreach ($content as $field => $value) {
            if ($field === 'picture') {
                $content[$field] = is_string($value) && isset($made[$value])
                    ? ['name' => $value, ...$made[$value]]
                    : null;
            } elseif (is_array($value)) {
                $content[$field] = self::withPictures($value, $made);
            }
        }

        return $content;
    }
}
