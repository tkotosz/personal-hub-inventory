<?php

declare(strict_types=1);

namespace App\Domain;

/** What a reminder is about: the warranty running out, or the last day to send it back. */
enum ReminderKind: string
{
    case Warranty = 'warranty';
    case Return = 'return';

    /**
     * Days before the date, each at 09:00: 30 and 7 for a warranty, 2 and 0 for a return.
     *
     * @return list<int>
     */
    public function daysBefore(): array
    {
        return match ($this) {
            self::Warranty => [30, 7],
            self::Return => [2, 0],
        };
    }
}
