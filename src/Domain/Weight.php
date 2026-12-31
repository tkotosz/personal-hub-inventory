<?php

declare(strict_types=1);

namespace App\Domain;

/** What one piece of a thing weighs, in whole grams from 1 to 1 000 000, and where that is from. */
final readonly class Weight
{
    public const int MAX = 1000000;

    private function __construct(public int $grams, public WeightSource $from)
    {
    }

    /** @param list<string> $path the weight's field */
    public static function from(int $grams, string $from, array $path): self|InvalidInput
    {
        $source = WeightSource::tryFrom($from);
        if ($source === null) {
            return new InvalidInput('INVALID_WEIGHT', [...$path, 'from'], 'A weight is from the SCALE or the MAKER.');
        }

        return $grams < 1 || $grams > self::MAX
            ? new InvalidInput('INVALID_WEIGHT', [...$path, 'grams'], 'A weight is 1 to 1000000 grams.')
            : new self($grams, $source);
    }
}
