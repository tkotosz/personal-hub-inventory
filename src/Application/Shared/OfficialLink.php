<?php

declare(strict_types=1);

namespace App\Application\Shared;

use App\Domain\Entry;
use App\Domain\Ids;
use App\Domain\InvalidInput;

/**
 * An item's official page, given by its address: the item's own link of that address, or a new one.
 * The result is the link's entry; null when no address was given.
 */
final readonly class OfficialLink
{
    public function __construct(private Ids $ids, private OwnerClock $clock)
    {
    }

    /** @param list<Entry> $entries the item's */
    public function find(string $itemId, ?string $address, array $entries): Entry|InvalidInput|null
    {
        $address = trim($address ?? '');
        if ($address === '') {
            return null;
        }
        foreach ($entries as $entry) {
            if ($entry->url === $address) {
                return $entry;
            }
        }
        $link = Entry::link($this->ids->next(), $itemId, $this->clock->now(), $address, null);

        return $link instanceof InvalidInput
            ? new InvalidInput($link->code, ['input', 'officialLink'], $link->message)
            : $link;
    }
}
