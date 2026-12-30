<?php

declare(strict_types=1);

namespace App\Application\PutAwayOrder\Data;

/**
 * The command: the order, the items made of it (none: nothing stays), and whether more of it is
 * still to come.
 */
final readonly class PuttingAway
{
    /** @param list<KeptItem> $items */
    public function __construct(
        public string $id,
        public array $items = [],
        public bool $restToCome = false,
    ) {
    }
}
