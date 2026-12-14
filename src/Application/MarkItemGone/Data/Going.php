<?php

declare(strict_types=1);

namespace App\Application\MarkItemGone\Data;

use App\Application\Shared\MoneyInput;

/**
 * The command: the item, how it went (`RETURNED`, `SOLD`, `GIVEN_AWAY`, `THROWN_OUT`, `LOST`,
 * `BROKEN`), the day (`YYYY-MM-DD`, today when null) and, for a return or a sale, an amount.
 */
final readonly class Going
{
    public function __construct(
        public string $id,
        public string $status,
        public ?string $on = null,
        public ?MoneyInput $amount = null,
    ) {
    }
}
