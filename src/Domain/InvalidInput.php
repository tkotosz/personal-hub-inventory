<?php

declare(strict_types=1);

namespace App\Domain;

use Turnout\Pipeline\DomainError;

/**
 * Something the owner (or Claude) gave that is not allowed: a name too long, an amount that is no
 * amount, a link that is no web address. `code` for clients, `path` the input field it is
 * about, `message` in words.
 */
final readonly class InvalidInput implements DomainError
{
    /** @param list<string> $path */
    public function __construct(public string $code, public array $path, public string $message)
    {
    }
}
