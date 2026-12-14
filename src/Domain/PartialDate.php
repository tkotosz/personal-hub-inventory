<?php

declare(strict_types=1);

namespace App\Domain;

use function Safe\preg_match;

/**
 * A day, a month or only a year (`2024-03-15`, `2024-03`, `2024`): when an item arrived. Old
 * things often have only a year.
 */
final readonly class PartialDate
{
    private function __construct(private string $date)
    {
    }

    /** The date, or null when the text names none (`2024-13`, `2024-02-30`, `15.03.2024`). */
    public static function from(string $text): ?self
    {
        if (preg_match('/^(\d{4})(?:-(\d{2})(?:-(\d{2}))?)?$/', $text, $parts) !== 1 || !isset($parts[1])) {
            return null;
        }
        $year = (int) $parts[1];
        $month = isset($parts[2]) ? (int) $parts[2] : null;
        $day = isset($parts[3]) ? (int) $parts[3] : null;
        if ($year < 1800 || $year > 2200 || ($month !== null && ($month < 1 || $month > 12))) {
            return null;
        }
        if ($month !== null && $day !== null && !checkdate($month, $day, $year)) {
            return null;
        }

        return new self($text);
    }

    /** A whole day as a partial date. */
    public static function ofDay(Day $day): self
    {
        return new self($day->iso);
    }

    public function asString(): string
    {
        return $this->date;
    }

    /** The day itself when it names one, else null (a month or a year only). */
    public function day(): ?Day
    {
        return strlen($this->date) === 10 ? Day::from($this->date) : null;
    }

    /** Its first day: the day itself, the month's first, or the year's first (for sorting and ranges). */
    public function firstDay(): Day
    {
        return Day::of($this->year(), strlen($this->date) >= 7 ? (int) substr($this->date, 5, 2) : 1, 1)
            ->plusDays(strlen($this->date) === 10 ? (int) substr($this->date, 8, 2) - 1 : 0);
    }

    public function year(): int
    {
        return (int) substr($this->date, 0, 4);
    }

    public function equals(self $other): bool
    {
        return $this->date === $other->date;
    }
}
