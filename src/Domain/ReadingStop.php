<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use DateTimeZone;

/**
 * The time the mails about orders are not read, from the first round that stopped until one does
 * not. The owner is told once: at once when only they can help (credit, the key), else when it has
 * lasted some hours, as most errors pass by themselves. `told`: the key of the last notification.
 */
final readonly class ReadingStop
{
    public const int PATIENCE_HOURS = 3;

    public function __construct(public DateTimeImmutable $since, public ?string $told = null)
    {
    }

    /** What to tell now, null when nothing or when it was told. */
    public function due(ReadingFailed $failed, int $waiting, DateTimeImmutable $now): ?Notification
    {
        $since = $this->since->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
        $key = 'order-mails:' . ($failed->needs->value ?? 'stopped') . ":$since";
        $lasts = $now >= $this->since->modify('+' . self::PATIENCE_HOURS . ' hours');
        if ($this->told === $key || ($failed->needs === null && ($this->told !== null || !$lasts))) {
            return null;
        }
        $mails = $waiting === 1 ? '1 mail waits' : "$waiting mails wait";

        return match ($failed->needs) {
            ReadingNeeds::Credit => self::notification(
                $key,
                'Order mails are not read: no API credit',
                "$mails. They are read by themselves once Anthropic has credit again.",
                '/orders',
            ),
            ReadingNeeds::Key => self::notification(
                $key,
                'Order mails are not read: Anthropic key',
                "$mails. The key was refused, or inventory was not given one: see Connections.",
                '/connections',
            ),
            null => self::notification(
                $key,
                'Order mails are not read',
                "$mails, for " . self::PATIENCE_HOURS . " hours now. {$failed->reason}.",
                '/orders',
            ),
        };
    }

    public function told(Notification $notification): self
    {
        return new self($this->since, $notification->dedupeKey);
    }

    private static function notification(string $key, string $title, string $text, string $link): Notification
    {
        return new Notification($key, $title, $text, $link, Urgency::Normal);
    }
}
