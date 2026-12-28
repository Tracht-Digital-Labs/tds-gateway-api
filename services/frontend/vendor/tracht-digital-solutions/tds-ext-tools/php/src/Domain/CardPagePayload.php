<?php
declare(strict_types=1);

namespace Tds\Ext\Tools\Domain;

/**
 * Validates a digital business card before it is stored, and returns it in
 * its one canonical shape.
 *
 * The card is shown publicly under tracht-digital.de, the domain the session
 * cookie lives on, so this class is the security boundary, not a convenience:
 *
 *  - only known fields survive; everything else in the body is dropped;
 *  - every string is plain text with control characters removed and a hard
 *    length cap; the site renders it as text, never as HTML;
 *  - every address is `https:` with a real host, so no `javascript:` or
 *    `data:` link can reach a visitor; phone and mail become `tel:` and
 *    `mailto:` only on the site, from values checked here;
 *  - colours are a choice from the palette, never a CSS value.
 */
final class CardPagePayload
{
    /** The catalog id of the card tool; its premium stage unlocks saving. */
    public const TOOL_ID = 'digital-businesscard';

    public const SCHEMA = 1;

    /** @var list<string> */
    public const THEMES = ['navy', 'bordeaux'];

    /** @var list<string> */
    public const PROFILE_KINDS = ['linkedin', 'xing', 'github', 'instagram', 'facebook', 'youtube', 'tiktok', 'x', 'behance', 'dribbble'];

    private const MAX_PAGES = 6;

    /**
     * Words a card may not take as its address: the site's own routes, and
     * anything that could pass for an official Tracht Digital page.
     *
     * @var list<string>
     */
    private const RESERVED = [
        'about', 'admin', 'api', 'app', 'assets', 'auth', 'card', 'cards', 'datenschutz', 'de', 'en',
        'favicon', 'help', 'hilfe', 'impressum', 'install', 'karte', 'karten', 'kontakt', 'login', 'logout',
        'neu', 'new', 'null', 'premium', 'robots', 'settings', 'shop', 'sitemap', 'static', 'support',
        'test', 'tools', 'undefined', 'visitenkarte', 'www',
    ];

    /** @var list<string> */
    private const RESERVED_PREFIXES = ['tracht', 'tds'];

    /**
     * Why a slug cannot be used, or null if it can. Taken or free is the
     * database's answer; this is only the rule.
     */
    public static function slugError(string $slug): ?string
    {
        if (preg_match('/^[a-z0-9](?:[a-z0-9-]{1,38}[a-z0-9])$/', $slug) !== 1 || str_contains($slug, '--')) {
            return 'Die Adresse braucht 3 bis 40 Zeichen: a–z, 0–9 und einzelne Bindestriche, nicht am Rand.';
        }
        if (in_array($slug, self::RESERVED, true)) {
            return 'Diese Adresse ist reserviert.';
        }
        foreach (self::RESERVED_PREFIXES as $prefix) {
            if (str_starts_with($slug, $prefix)) {
                return 'Adressen, die mit „' . $prefix . '“ beginnen, sind reserviert.';
            }
        }
        return null;
    }

    /**
     * @param array<string,mixed> $body `{slug, published, data}`
     * @return array{slug:string,published:bool,data:array<string,mixed>,json:string}|string the card, or an error message
     */
    public static function parse(array $body): array|string
    {
        $slug = strtolower(trim((string) ($body['slug'] ?? '')));
        if (($error = self::slugError($slug)) !== null) {
            return $error;
        }
        $data = $body['data'] ?? null;
        if (!is_array($data) || ($data !== [] && array_is_list($data))) {
            return 'Keine gültige Karte.';
        }
        $card = self::card($data);
        if (is_string($card)) {
            return $card;
        }
        $json = json_encode($card, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($json)) {
            return 'Keine gültige Karte.';
        }
        return ['slug' => $slug, 'published' => (bool) ($body['published'] ?? false), 'data' => $card, 'json' => $json];
    }

    /**
     * @param array<string,mixed> $data
     * @return array<string,mixed>|string
     */
    private static function card(array $data): array|string
    {
        $name = self::text($data['name'] ?? '', 80);
        if ($name === '') {
            return 'Bitte einen Namen angeben.';
        }

        $phone = self::phone($data['phone'] ?? '');
        $mobile = self::phone($data['mobile'] ?? '');
        if ($phone === false || $mobile === false) {
            return 'Telefonnummern bitte nur mit Ziffern, Leerzeichen, +, /, ( ) und -.';
        }
        $email = self::text($data['email'] ?? '', 120);
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return 'Die E-Mail-Adresse ist ungültig.';
        }
        if ($phone === '' && $mobile === '' && $email === '') {
            return 'Bitte mindestens Telefon, Mobil oder E-Mail angeben.';
        }

        $website = self::url($data['website'] ?? '');
        $imprint = self::url($data['imprint'] ?? '');
        if ($website === false || $imprint === false) {
            return 'Website und Impressum brauchen eine vollständige https-Adresse.';
        }

        $pages = [];
        foreach (self::listOf($data['pages'] ?? []) as $page) {
            $label = self::text($page['label'] ?? '', 40);
            $url = self::url($page['url'] ?? '');
            if ($label === '' && ($url === '' || $url === false)) {
                continue;
            }
            if ($label === '' || $url === '' || $url === false) {
                return 'Jeder Link braucht einen Namen und eine https-Adresse.';
            }
            $pages[] = ['label' => $label, 'url' => $url];
        }
        if (count($pages) > self::MAX_PAGES) {
            return 'Höchstens ' . self::MAX_PAGES . ' Links.';
        }

        $profiles = [];
        foreach (self::listOf($data['profiles'] ?? []) as $profile) {
            $kind = (string) ($profile['kind'] ?? '');
            $url = self::url($profile['url'] ?? '');
            if ($url === '') {
                continue;
            }
            if (!in_array($kind, self::PROFILE_KINDS, true)) {
                return 'Unbekanntes Profil.';
            }
            if ($url === false) {
                return 'Profile brauchen eine vollständige https-Adresse.';
            }
            $profiles[$kind] = ['kind' => $kind, 'url' => $url];
        }

        $theme = (string) ($data['theme'] ?? 'navy');
        return [
            'schema' => self::SCHEMA,
            'name' => $name,
            'role' => self::text($data['role'] ?? '', 120),
            'company' => self::text($data['company'] ?? '', 80),
            'bio' => self::text($data['bio'] ?? '', 400),
            'place' => self::text($data['place'] ?? '', 80),
            'theme' => in_array($theme, self::THEMES, true) ? $theme : 'navy',
            'phone' => $phone,
            'mobile' => $mobile,
            'whatsapp' => $mobile !== '' && (bool) ($data['whatsapp'] ?? false),
            'email' => $email,
            'website' => $website,
            'pages' => $pages,
            'profiles' => array_values($profiles),
            'imprint' => $imprint,
        ];
    }

    /** Plain text: control characters out (line breaks included), trimmed, capped. */
    private static function text(mixed $value, int $max): string
    {
        if (!is_string($value)) {
            return '';
        }
        $clean = preg_replace('/[\x00-\x1f\x7f]+/u', ' ', $value) ?? '';
        return mb_substr(trim(preg_replace('/\s{2,}/u', ' ', $clean) ?? ''), 0, $max);
    }

    /** '' for empty, false for invalid, else the number as typed. */
    private static function phone(mixed $value): string|false
    {
        $phone = self::text($value, 30);
        if ($phone === '') {
            return '';
        }
        return preg_match('~^\+?[0-9][0-9 /()-]{4,28}$~', $phone) === 1 ? $phone : false;
    }

    /** '' for empty, false for anything but an https address with a real host. */
    private static function url(mixed $value): string|false
    {
        $url = self::text($value, 300);
        if ($url === '') {
            return '';
        }
        if (preg_match('/\s/u', $url) === 1 || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }
        $parts = parse_url($url);
        $host = (string) ($parts['host'] ?? '');
        if (($parts['scheme'] ?? '') !== 'https' || !str_contains($host, '.') || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }
        return $url;
    }

    /** @return list<array<string,mixed>> the array entries of a list, nothing else */
    private static function listOf(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }
        return array_values(array_filter($value, 'is_array'));
    }
}
