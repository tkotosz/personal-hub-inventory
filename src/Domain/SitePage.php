<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** A kit on the owner's site: its address there, and since when. */
final readonly class SitePage
{
    /** @param bool $isShown false while there is nothing of it visitors may see, such as of a bike that was sold */
    public function __construct(public string $slug, public DateTimeImmutable $publishedAt, public bool $isShown)
    {
    }
}
