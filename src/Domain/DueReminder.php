<?php

declare(strict_types=1);

namespace App\Domain;

/** A reminder whose moment has come: which item, about what, for which date, which step, and what it says. */
final readonly class DueReminder
{
    public function __construct(
        public string $itemId,
        public ReminderKind $kind,
        public Day $day,
        public int $daysBefore,
        public Notification $notification,
    ) {
    }

    /** What names it among the reminders sent: `<kind>|<day>|<step>`. */
    public function key(): string
    {
        return self::keyOf($this->kind, $this->day, $this->daysBefore);
    }

    public static function keyOf(ReminderKind $kind, Day $day, int $daysBefore): string
    {
        return "{$kind->value}|{$day->iso}|{$daysBefore}d";
    }
}
