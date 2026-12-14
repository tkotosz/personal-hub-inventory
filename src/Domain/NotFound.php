<?php

declare(strict_types=1);

namespace App\Domain;

use Turnout\Pipeline\DomainError;

/** Nothing with the id given (an item, a purchase, a category, an entry), or a deleted item. */
final readonly class NotFound implements DomainError
{
    public function __construct(public string $id, public string $message = 'No such item')
    {
    }
}
