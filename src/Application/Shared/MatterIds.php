<?php

declare(strict_types=1);

namespace App\Application\Shared;

use App\Domain\InvalidInput;
use App\Domain\MatterId;

/** Matter ids as given, checked: each a UUID, the same one twice kept once. */
final readonly class MatterIds
{
    /**
     * @param list<string> $given
     * @return list<string>|InvalidInput
     */
    public static function read(array $given): array|InvalidInput
    {
        $ids = [];
        foreach ($given as $text) {
            $id = MatterId::from($text, 'matterIds');
            if ($id instanceof InvalidInput) {
                return $id;
            }
            $ids[$id] = $id;
        }

        return array_values($ids);
    }
}
