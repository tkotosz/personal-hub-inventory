<?php

declare(strict_types=1);

namespace App\Application\SendReminders\Component;

use App\Application\SendReminders\Data\ReminderRound;
use App\Application\SendReminders\Data\RemindersSent;
use App\Application\Shared\OwnerClock;
use App\Domain\Inventory;
use App\Domain\Reminders;

/**
 * Every item in use's reminders due now sent, each once (`inventory.notification.requested`
 * through the notifier). The store can be down: that throws.
 */
final readonly class SendDue
{
    public function __construct(private Inventory $inventory, private OwnerClock $clock)
    {
    }

    public function __invoke(ReminderRound $round): RemindersSent
    {
        $now = $this->clock->now();
        $count = 0;
        foreach ($this->inventory->items() as $item) {
            if (!$item->isInUse() || ($item->facts->warrantyUntil === null && $item->facts->returnBy === null)) {
                continue;
            }
            $due = Reminders::due($item, $now, $this->clock->zone, $this->inventory->sentReminders($item->id));
            foreach ($due as $reminder) {
                $count += $this->inventory->remind($reminder) ? 1 : 0;
            }
        }

        return new RemindersSent($count);
    }
}
