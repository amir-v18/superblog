<?php

namespace App\Support;

/**
 * Customer web addresses compare by site, not by spelling (decided 7 December 2026): http/https, a leading
 * "www.", host letter case and a trailing slash do not matter. The path and query still do, so two product
 * pages on the same site stay different links.
 */
class CustomerUrl
{
    private const BARE_DOMAIN = '/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]*(?::\d+)?(?:[\/?#]|$)/i';

    /** "vaning18.se/x" becomes "https://vaning18.se/x"; anything else is returned trimmed and unchanged. */
    public static function withScheme(?string $input): ?string
    {
        if ($input === null) {
            return null;
        }

        $input = trim($input);

        return preg_match(self::BARE_DOMAIN, $input) === 1 ? 'https://'.$input : $input;
    }

    /** Lowercase host without a trailing dot or a leading "www." (kept when nothing else would remain). */
    public static function host(?string $host): ?string
    {
        $host = rtrim(strtolower(trim((string) $host)), '.');
        if ($host === '') {
            return null;
        }

        return str_starts_with($host, 'www.') && str_contains(substr($host, 4), '.') ? substr($host, 4) : $host;
    }

    /** Comparison key for an http(s) URL, or null for other URLs. */
    public static function key(?string $url): ?string
    {
        $parts = parse_url(trim((string) $url));
        if (! is_array($parts) || ! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)) {
            return null;
        }

        $host = self::host($parts['host'] ?? null);
        if ($host === null) {
            return null;
        }

        $port = isset($parts['port']) ? ':'.$parts['port'] : '';
        $path = rtrim($parts['path'] ?? '', '/');
        $query = isset($parts['query']) && $parts['query'] !== '' ? '?'.$parts['query'] : '';

        return $host.$port.$path.$query;
    }

    public static function same(?string $left, ?string $right): bool
    {
        $leftKey = self::key($left);

        return $leftKey !== null && $leftKey === self::key($right);
    }
}
