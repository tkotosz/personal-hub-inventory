<?php

declare(strict_types=1);

namespace App\Application\ShowKitOnSite\Component;

use App\Application\Shared\OwnerClock;
use App\Application\Shared\SlugFor;
use App\Application\ShowKitOnSite\Data\KitToShow;
use App\Domain\InvalidInput;
use App\Domain\Inventory;
use App\Domain\Kit;
use App\Domain\KitCopies;
use App\Domain\Kits;
use App\Domain\KitSlug;
use App\Domain\NotAllowed;
use App\Domain\NotFound;
use App\Domain\Site;
use App\Domain\SiteKits;

/** The kit put on the site, when there is anything of it that visitors may see. The store can be down: that throws. */
final readonly class PutOn
{
    public function __construct(
        private Site $site,
        private Kits $kits,
        private Inventory $inventory,
        private SiteKits $pages,
        private SlugFor $slugs,
        private OwnerClock $clock,
    ) {
    }

    public function __invoke(KitToShow $command): Kit|InvalidInput|NotFound|NotAllowed
    {
        if (!$this->site->isThere()) {
            return new NotAllowed('NO_SITE', 'This hub has no public site: SITE_BASE_URL is not set.');
        }
        $kit = $this->kits->kit($command->kitId);
        if ($kit === null) {
            return new NotFound($command->kitId, 'No such kit');
        }
        $slug = KitSlug::from($command->slug ?? $this->slugs->kit($kit));
        if ($slug instanceof InvalidInput) {
            return $slug;
        }
        $items = [];
        foreach ($kit->content->itemIds() as $id) {
            $item = $this->inventory->item($id);
            if ($item !== null) {
                $items[$id] = $item;
            }
        }
        if (!new KitCopies([$kit->id => $kit], $items, [])->hasAny($kit)) {
            return new NotAllowed(
                'NOTHING_TO_SHOW',
                'There is nothing in this kit that visitors may see: only private things, or what is gone.',
            );
        }

        return $this->pages->putOn($kit->id, $slug, $this->clock->now())
            ? $kit
            : new InvalidInput('SLUG_TAKEN', ['input', 'slug'], 'Another kit has or had this address.');
    }
}
