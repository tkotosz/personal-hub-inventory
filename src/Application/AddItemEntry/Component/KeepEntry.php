<?php

declare(strict_types=1);

namespace App\Application\AddItemEntry\Component;

use App\Application\AddItemEntry\Data\AddedEntry;
use App\Application\AddItemEntry\Data\NewEntry;
use App\Application\Shared\LoadItem;
use App\Application\Shared\OwnerClock;
use App\Domain\Entry;
use App\Domain\EntryKind;
use App\Domain\FileRef;
use App\Domain\FileRole;
use App\Domain\Ids;
use App\Domain\InvalidInput;
use App\Domain\Inventory;
use App\Domain\NotFound;
use DateTimeImmutable;

/** The entry made and kept in the item's timeline, the item touched. The store can be down: that throws. */
final readonly class KeepEntry
{
    public function __construct(
        private LoadItem $load,
        private Inventory $inventory,
        private Ids $ids,
        private OwnerClock $clock,
    ) {
    }

    public function __invoke(NewEntry $new): AddedEntry|InvalidInput|NotFound
    {
        $item = $this->load->existing($new->itemId);
        if ($item instanceof NotFound) {
            return $item;
        }
        $now = $this->clock->now();
        $id = $this->ids->next();
        $entry = match (EntryKind::tryFrom($new->kind)) {
            EntryKind::Note => Entry::note($id, $item->id, $now, $new->text ?? ''),
            EntryKind::Link => Entry::link($id, $item->id, $now, $new->url ?? '', $new->title),
            EntryKind::File => self::file($id, $item->id, $now, $new),
            null => new InvalidInput('INVALID_ENTRY', ['input', 'kind'], 'An entry is a NOTE, a LINK or a FILE.'),
        };
        if ($entry instanceof InvalidInput) {
            return $entry;
        }
        $touched = $item->touched($now);
        $this->inventory->addEntry($entry, $touched);

        return new AddedEntry($entry, $touched);
    }

    private static function file(string $id, string $itemId, DateTimeImmutable $at, NewEntry $new): Entry|InvalidInput
    {
        $role = FileRole::tryFrom($new->role ?? 'OTHER');
        if ($role === null) {
            return new InvalidInput(
                'INVALID_FILE',
                ['input', 'role'],
                'A role is RECEIPT, WARRANTY, MANUAL, PHOTO or OTHER.',
            );
        }
        $file = FileRef::from($new->fileId, $new->path, $new->name, $new->mediaType, $new->size);

        return $file instanceof InvalidInput ? $file : Entry::file($id, $itemId, $at, $file, $role);
    }
}
