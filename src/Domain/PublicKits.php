<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

/** What visitors of the owner's site read: the copies made for them, and nothing they were made of. */
interface PublicKits
{
    /**
     * Every kit on the site, by name; those that describe an item (a bike) after the others.
     *
     * @return list<PublicKit>
     * @throws RuntimeException
     */
    public function all(): array;

    /**
     * The one an address leads to, also one it had before.
     *
     * @throws RuntimeException
     */
    public function at(string $slug): ?PublicKit;

    /**
     * A picture as WebP, `small` or `large`, by the name visitors know it by.
     *
     * @throws RuntimeException
     */
    public function picture(string $name, string $size): ?string;
}
