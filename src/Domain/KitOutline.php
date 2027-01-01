<?php

declare(strict_types=1);

namespace App\Domain;

use function Safe\preg_match;
use function Safe\preg_match_all;

/**
 * The outline of a bag on a photo: a closed path as SVG writes one, of curves and lines between absolute points
 * (`M376 342C369 342 359 349 354 354 … Z`).
 */
final readonly class KitOutline
{
    public const int MAX_PATH = 10000;

    private function __construct(public string $bag, public string $path)
    {
    }

    /**
     * The outline, or what is wrong with it.
     *
     * @param list<string> $field the path's
     */
    public static function from(string $bag, string $path, array $field): self|InvalidInput
    {
        $path = trim($path);
        $point = '-?\d{1,5}(?:\.\d{1,3})?[ ,]-?\d{1,5}(?:\.\d{1,3})?';
        $isPath = strlen($path) <= self::MAX_PATH
            && preg_match("/^M ?$point(?: ?C ?{$point}[ ,]{$point}[ ,]$point| ?L ?$point)++ ?Z$/D", $path) === 1;

        return $isPath ? new self($bag, $path) : new InvalidInput(
            'INVALID_OUTLINE',
            $field,
            'An outline is one closed path of absolute points (M, C, L and Z), at most 10000 characters.',
        );
    }

    /** Whether it is on a photo of this size; a curve's own points may be a little outside. */
    public function isWithin(int $width, int $height): bool
    {
        preg_match_all('/-?[\d.]+/', $this->path, $numbers);
        foreach ($numbers[0] as $index => $number) {
            $side = $index % 2 === 0 ? $width : $height;
            if ((float) $number < -0.1 * $side || (float) $number > 1.1 * $side) {
                return false;
            }
        }

        return true;
    }
}
