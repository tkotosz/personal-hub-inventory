<?php

declare(strict_types=1);

namespace App\Domain;

use Safe\Exceptions\UrlException;

use function Safe\parse_url;

/** An http or https address, at most 2000 characters: a link, an order in a shop's account. */
final readonly class WebAddress
{
    public const int MAX = 2000;

    /**
     * The address trimmed, or why it is none.
     *
     * @param list<string> $path
     */
    public static function from(string $url, array $path, string $code): string|InvalidInput
    {
        $url = trim($url);
        try {
            $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
            $host = parse_url($url, PHP_URL_HOST);
        } catch (UrlException) {
            $scheme = '';
            $host = null;
        }
        $isWeb = in_array($scheme, ['http', 'https'], true) && is_string($host) && $host !== '';

        return !$isWeb || mb_strlen($url) > self::MAX
            ? new InvalidInput($code, $path, 'A link is an http or https address, at most 2000 characters.')
            : $url;
    }

    /** Whether it has a user name or a password in it (`https://anna:secret@example.org`), which nobody else may read. */
    public static function hasLogin(string $url): bool
    {
        try {
            return parse_url($url, PHP_URL_USER) !== null || parse_url($url, PHP_URL_PASS) !== null;
        } catch (UrlException) {
            return false;
        }
    }
}
