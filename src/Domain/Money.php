<?php

declare(strict_types=1);

namespace App\Domain;

use function Safe\preg_match;

/**
 * An amount of money in one currency, kept in minor units (cents; HUF has two decimals in
 * ISO 4217 too): `412300.00 HUF` is 41 230 000. Written as a decimal (`412300.00`). Never
 * negative; amounts of different currencies are never added together.
 */
final readonly class Money
{
    public const int MAX_MINOR = 100_000_000_000_00;

    private function __construct(public int $minor, public Currency $currency)
    {
    }

    /**
     * The amount a decimal gives (`24.99`, `412300`, `412 300,50`: spaces and a decimal comma are
     * allowed), at most two decimals, or why it is none.
     *
     * @param list<string> $path
     */
    public static function from(string $amount, Currency $currency, array $path): self|InvalidInput
    {
        $text = str_replace([' ', "\u{a0}", "\u{202f}", ','], ['', '', '', '.'], trim($amount));
        if (preg_match('/^(\d{1,13})(?:\.(\d{1,2}))?$/', $text, $parts) !== 1 || !isset($parts[1])) {
            return new InvalidInput(
                'INVALID_MONEY',
                $path,
                'An amount is a number with at most two decimals, not negative: 24.99, 412300.',
            );
        }
        $minor = (int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '', 2, '0');

        return $minor > self::MAX_MINOR
            ? new InvalidInput('INVALID_MONEY', $path, 'The amount is too large.')
            : new self($minor, $currency);
    }

    /** As kept (a store reading it back). */
    public static function ofMinor(int $minor, Currency $currency): self
    {
        return new self(max(0, $minor), $currency);
    }

    /** `412300.00` */
    public function decimal(): string
    {
        return sprintf('%d.%02d', intdiv($this->minor, 100), $this->minor % 100);
    }

    public function equals(self $other): bool
    {
        return $this->minor === $other->minor && $this->currency->equals($other->currency);
    }
}
