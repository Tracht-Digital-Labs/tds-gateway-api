<?php
declare(strict_types=1);

namespace Tds\Ext\Analytics\Support;

/** One spelling per page, so a page is one row in every report. */
final class Paths
{
    /** Pages whose last segment is a key: the shop's order pages open with nothing but the token in the address. */
    private const TOKEN_PAGES = '#^(/bestellung|/en/order)/[^/]+/?$#';

    /** Replaces a secret in the address. Applied before a path is stored. */
    public static function withoutToken(string $path): string
    {
        return (string) preg_replace(self::TOKEN_PAGES, '$1/*', $path);
    }

    /** The public sites answer `/x` and `/x/` alike, so both are stored. */
    public static function canonical(string $path): string
    {
        return $path === '/' ? $path : rtrim(self::withoutToken($path), '/');
    }
}
