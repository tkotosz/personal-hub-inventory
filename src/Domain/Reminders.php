<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use DateTimeZone;

/**
 * When an item reminds the owner, and what the reminders say: its warranty 30 and 7 days before
 * it runs out, its return window 2 days before the last day and on the day, each at 09:00, only
 * while it is in use.
 *
 * A step is due when its moment has come, not more than a day ago (a worker that was down does not
 * send a pile of stale reminders), not before the item was added, and not sent before for that
 * date. A date changed later gets reminders for the new date; steps already sent stay sent.
 */
final readonly class Reminders
{
    public const string AT = '09:00';

    /**
     * The reminders of an item due now.
     *
     * @param list<string> $sent the keys of those sent before (`DueReminder::key()`)
     * @return list<DueReminder>
     */
    public static function due(Item $item, DateTimeImmutable $now, DateTimeZone $zone, array $sent): array
    {
        if (!$item->isInUse()) {
            return [];
        }
        $sent = array_flip($sent);
        $due = [];
        foreach (self::dates($item) as [$kind, $day]) {
            foreach ($kind->daysBefore() as $before) {
                $moment = $day->plusDays(-$before)->at(self::AT, $zone);
                $isDue = $moment <= $now && $moment > $now->modify('-1 day') && $moment >= $item->createdAt;
                if ($isDue && !isset($sent[DueReminder::keyOf($kind, $day, $before)])) {
                    $due[] = new DueReminder(
                        $item->id,
                        $kind,
                        $day,
                        $before,
                        self::notification($item, $kind, $day, $before),
                    );
                }
            }
        }

        return $due;
    }

    /** When its next reminder goes out (after now), or null when none will. */
    public static function next(Item $item, DateTimeImmutable $now, DateTimeZone $zone): ?DateTimeImmutable
    {
        if (!$item->isInUse()) {
            return null;
        }
        $next = null;
        foreach (self::dates($item) as [$kind, $day]) {
            foreach ($kind->daysBefore() as $before) {
                $moment = $day->plusDays(-$before)->at(self::AT, $zone);
                if ($moment > $now && ($next === null || $moment < $next)) {
                    $next = $moment;
                }
            }
        }

        return $next;
    }

    /** @return list<array{ReminderKind, Day}> */
    private static function dates(Item $item): array
    {
        $dates = [];
        if ($item->facts->warrantyUntil !== null) {
            $dates[] = [ReminderKind::Warranty, $item->facts->warrantyUntil];
        }
        if ($item->facts->returnBy !== null) {
            $dates[] = [ReminderKind::Return, $item->facts->returnBy];
        }

        return $dates;
    }

    private static function notification(Item $item, ReminderKind $kind, Day $day, int $before): Notification
    {
        $name = $item->facts->name->asString();
        $when = match ($before) {
            0 => 'today',
            1 => 'tomorrow',
            default => "in $before days",
        };
        [$title, $text] = match ($kind) {
            ReminderKind::Warranty => [
                "Warranty ends $when: $name",
                "On $day->iso. Check it works while it is still covered.",
            ],
            ReminderKind::Return => [
                $before === 0 ? "Last day to send back: $name" : "Return window closes $when: $name",
                "The last day to send it back is $day->iso.",
            ],
        };

        return new Notification(
            "{$kind->value}:{$item->id}:{$day->iso}:{$before}d",
            $title,
            $text,
            "/inventory/$item->id",
            Urgency::Normal,
        );
    }
}
