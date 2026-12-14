<?php

declare(strict_types=1);

namespace App\Domain;

use function Safe\preg_match;

/**
 * The id of a matter in personal-hub's matters service: a UUID. Inventory keeps the links between
 * its items and matters; it never asks matters whether one exists.
 */
final readonly class MatterId
{
    private const string UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/';

    /** The id, lower case, or why the text is none. */
    public static function from(string $text, string $field = 'matterId'): string|InvalidInput
    {
        $id = strtolower(trim($text));

        return preg_match(self::UUID, $id) === 1
            ? $id
            : new InvalidInput('INVALID_MATTER', ['input', $field], "A matter's id is a UUID.");
    }
}
