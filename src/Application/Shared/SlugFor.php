<?php

declare(strict_types=1);

namespace App\Application\Shared;

use App\Domain\Kit;
use App\Domain\KitSlug;
use App\Domain\SiteKits;
use RuntimeException;

/** What the address of a kit on the owner's site is called until the owner calls it something else. */
final readonly class SlugFor
{
    public function __construct(private SiteKits $site)
    {
    }

    /**
     * The one it has or had, else one made from its name that is no other's.
     *
     * @throws RuntimeException the store is down
     */
    public function kit(Kit $kit): string
    {
        $had = $this->site->slugOf($kit->id);
        if ($had !== null) {
            return $had;
        }
        $suggested = KitSlug::suggested($kit->content->name);
        $slug = $suggested;
        for ($number = 2; !$this->site->isFree($slug, $kit->id); ++$number) {
            $slug = $suggested->numbered($number);
        }

        return $slug->asString();
    }
}
