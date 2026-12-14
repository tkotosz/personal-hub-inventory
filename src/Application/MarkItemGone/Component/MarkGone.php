<?php

declare(strict_types=1);

namespace App\Application\MarkItemGone\Component;

use App\Application\MarkItemGone\Data\Going;
use App\Application\Shared\DefaultCurrency;
use App\Application\Shared\ItemFields;
use App\Application\Shared\LoadItem;
use App\Application\Shared\OwnerClock;
use App\Domain\InvalidInput;
use App\Domain\Inventory;
use App\Domain\Item;
use App\Domain\ItemStatus;
use App\Domain\NotAllowed;
use App\Domain\NotFound;

/** The item marked gone, kept and announced (`inventory.item.gone`). The store can be down: that throws. */
final readonly class MarkGone
{
    public function __construct(
        private LoadItem $load,
        private Inventory $inventory,
        private OwnerClock $clock,
        private DefaultCurrency $currency,
    ) {
    }

    public function __invoke(Going $going): Item|InvalidInput|NotAllowed|NotFound
    {
        $item = $this->load->existing($going->id);
        if ($item instanceof NotFound) {
            return $item;
        }
        $status = ItemStatus::tryFrom($going->status);
        if ($status === null) {
            return new InvalidInput(
                'INVALID_STATUS',
                ['input', 'status'],
                'Gone is RETURNED, SOLD, GIVEN_AWAY, THROWN_OUT, LOST or BROKEN.',
            );
        }
        $on = ItemFields::day($going->on, 'on');
        if ($on instanceof InvalidInput) {
            return $on;
        }
        $amount = ItemFields::money($going->amount, $this->currency->currency, ['input', 'amount', 'amount']);
        if ($amount instanceof InvalidInput) {
            return $amount;
        }
        $gone = $item->gone($status, $on ?? $this->clock->today(), $amount, $this->clock->now());
        if ($gone instanceof Item) {
            $this->inventory->saveItem($gone, 'gone');
        }

        return $gone;
    }
}
