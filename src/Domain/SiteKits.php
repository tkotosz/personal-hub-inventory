<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use RuntimeException;

/**
 * Which kits are on the owner's site. Visitors get a copy of each (`KitCopies`), which is made anew in the same
 * transaction as every change of a kit or an item. It can be down: that throws.
 */
interface SiteKits
{
    /**
     * Those that are on it, by the kit's id.
     *
     * @return array<string, SitePage>
     * @throws RuntimeException
     */
    public function pages(): array;

    /**
     * The address a kit has on the site, or had before it was taken off; null when it never had one.
     *
     * @throws RuntimeException
     */
    public function slugOf(string $kitId): ?string;

    /**
     * Whether a kit may have this address: none that another kit has or had, also one deleted since.
     *
     * @throws RuntimeException
     */
    public function isFree(KitSlug $slug, string $kitId): bool;

    /**
     * Puts a kit on the site, or gives the one that is there another address (the one before leads to it); announced
     * as `inventory.kit.updated`.
     *
     * @return bool false: the address is another kit's, and nothing changed
     * @throws RuntimeException
     */
    public function putOn(string $kitId, KitSlug $slug, DateTimeImmutable $at): bool;

    /**
     * Takes it off, its copy and its pictures with it (`inventory.kit.updated`). Its address stays kept for it.
     *
     * @throws RuntimeException
     */
    public function takeOff(string $kitId): void;

    /**
     * Makes all copies anew: another version of this service may have changed a kit or an item without them, or made
     * them with other fields.
     *
     * @throws RuntimeException
     */
    public function renew(): void;
}
