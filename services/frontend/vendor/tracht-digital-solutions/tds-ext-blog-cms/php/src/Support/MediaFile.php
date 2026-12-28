<?php
declare(strict_types=1);

namespace Tds\Ext\BlogCms\Support;

/**
 * Rules for an article image: which formats, how big, how it is addressed and
 * how it is served. The format is read from the bytes, never from the client's
 * media type or file name. SVG is not accepted: article images are photos and
 * screenshots, and an SVG can carry script.
 */
final class MediaFile
{
    /** The panel scales an image down before it uploads, so this is generous. */
    public const MAX_BYTES = 3 * 1024 * 1024;

    /** Served with every image: no sniffing, nothing executable, cached for good. */
    public const HEADERS = [
        'X-Content-Type-Options' => 'nosniff',
        'Content-Security-Policy' => "default-src 'none'; sandbox",
        'Cache-Control' => 'public, max-age=31536000, immutable',
    ];

    private const TYPES = [
        IMAGETYPE_JPEG => 'image/jpeg',
        IMAGETYPE_PNG => 'image/png',
        IMAGETYPE_WEBP => 'image/webp',
    ];

    /** A fresh, unguessable address for one upload. */
    public static function newKey(): string
    {
        return bin2hex(random_bytes(12));
    }

    /** @return array{mime:string,width:int,height:int}|null null for anything that is not an accepted image */
    public static function inspect(string $bytes): ?array
    {
        $info = @getimagesizefromstring($bytes);
        if ($info === false || !isset(self::TYPES[$info[2]]) || $info[0] < 1 || $info[1] < 1) {
            return null;
        }
        return ['mime' => self::TYPES[$info[2]], 'width' => $info[0], 'height' => $info[1]];
    }

    /**
     * Add `&ai=1` to the address of every image in `$text` that is marked as
     * made with AI. The blog draws its label from the address. Done on every
     * read, so a mark set later also reaches articles written before.
     *
     * @param list<string> $aiKeys
     */
    public static function markAi(string $text, array $aiKeys): string
    {
        if ($aiKeys === []) {
            return $text;
        }
        return (string) preg_replace(
            '~/content/blog-media/(?:' . implode('|', $aiKeys) . ')\?size=\d+x\d+(?!&ai=)~',
            '$0&ai=1',
            $text,
        );
    }

    /** A file name safe to store and to show: anything outside `[A-Za-z0-9._-]` becomes `_`. */
    public static function sanitizeFilename(string $name): string
    {
        $safe = trim((string) preg_replace('/[^A-Za-z0-9._-]+/', '_', $name), '._-');
        return substr($safe === '' ? 'bild' : $safe, -255);
    }
}
