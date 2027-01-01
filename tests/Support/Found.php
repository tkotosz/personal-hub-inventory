<?php

declare(strict_types=1);

namespace App\Tests\Support;

use LogicException;

/** What is somewhere in an answer. */
final readonly class Found
{
    public static function at(mixed $answer, string|int ...$path): mixed
    {
        foreach ($path as $step) {
            if (!is_array($answer) || !array_key_exists($step, $answer)) {
                throw new LogicException('There is no ' . implode('.', $path));
            }
            $answer = $answer[$step];
        }

        return $answer;
    }

    public static function text(mixed $answer, string|int ...$path): string
    {
        $text = self::at($answer, ...$path);

        return is_string($text) ? $text : throw new LogicException(implode('.', $path) . ' is no text');
    }

    /** @return list<mixed> */
    public static function list(mixed $answer, string|int ...$path): array
    {
        $list = self::at($answer, ...$path);

        return is_array($list) ? array_values($list) : throw new LogicException(implode('.', $path) . ' is no list');
    }

    /** @return list<string> a text of each in a list */
    public static function texts(mixed $list, string $field): array
    {
        return array_map(static fn (mixed $one): string => self::text($one, $field), self::list($list));
    }
}
