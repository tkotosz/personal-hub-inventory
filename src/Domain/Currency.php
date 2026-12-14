<?php

declare(strict_types=1);

namespace App\Domain;

use function Safe\preg_match;

/** An ISO 4217 currency code: three capital letters (`HUF`, `EUR`). */
final readonly class Currency
{
    /** @param non-empty-string $code */
    private function __construct(public string $code)
    {
    }

    /** The currency, or why the text is none (lower case is taken as upper case). */
    public static function from(string $code, string $field = 'currency'): self|InvalidInput
    {
        $code = strtoupper(trim($code));

        return $code !== '' && preg_match('/^[A-Z]{3}$/', $code) === 1
            ? new self($code)
            : new InvalidInput('INVALID_MONEY', ['input', $field], 'A currency is an ISO 4217 code: HUF, EUR, USD.');
    }

    public function equals(self $other): bool
    {
        return $this->code === $other->code;
    }
}
