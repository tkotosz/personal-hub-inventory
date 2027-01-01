<?php

declare(strict_types=1);

namespace App\Domain;

/** What visitors of the owner's site get of a kit: they never reach what it was made of. */
final readonly class KitCopy
{
    /**
     * @param array<string, mixed> $content
     * @param string $position where it is among the others: the lowest one first
     * @param array<string, string> $pictures the ids of the files its pictures are made of, by the names visitors know
     */
    public function __construct(public array $content, public string $position, public array $pictures)
    {
    }
}
