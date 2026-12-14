<?php

declare(strict_types=1);

namespace App\Domain;

use Turnout\Pipeline\DomainError;

/**
 * A change the state does not allow: marking an item gone that is gone already, deleting a
 * category that still has items. `code` for clients, `message` in words.
 */
final readonly class NotAllowed implements DomainError
{
    public function __construct(public string $code, public string $message)
    {
    }
}
