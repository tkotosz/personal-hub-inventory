<?php

declare(strict_types=1);

namespace App\Application\Shared;

use App\Domain\Entry;
use App\Domain\Ids;
use App\Domain\InvalidInput;
use App\Domain\WebAddress;

/**
 * An item's official page, given by its address: the item's own link of that address, or a new one.
 * The result is the link's entry; null when no address was given. Visitors of the owner's site get the address, so one
 * with a user name or password in it is refused, also when it is a link of the item already.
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
        if (WebAddress::hasLogin($address)) {
            return new InvalidInput(
                'INVALID_ENTRY',
                ['input', 'officialLink'],
                'An official page has no user name or password in its address: others may see it.',
            );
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
