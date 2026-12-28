<?php
declare(strict_types=1);

namespace Tds\Ext\FreelancerPool\Domain;

/**
 * One validated sign-up from the public form.
 *
 * Built only through {@see fromInput()}, so the repository never sees an
 * unchecked value. Every limit here is mirrored by the landing page's form;
 * the server is the authority, the form only saves a round trip.
 */
final class PoolEntry
{
    public const WORK_MODES = ['remote', 'onsite', 'both'];
    public const MAX_LINKS = 5;
    public const LINK_MAX_LENGTH = 300;

    /**
     * The date of the consent text the form shows. Stored with every entry,
     * so a later wording change can tell which text a person agreed to.
     */
    public const CONSENT_VERSION = '2026-12-16';

    /** @param list<string> $links */
    private function __construct(
        public readonly string $name,
        public readonly string $email,
        public readonly ?string $phone,
        public readonly ?string $location,
        public readonly ?string $workMode,
        public readonly string $skills,
        public readonly ?string $message,
        public readonly array $links,
        public readonly string $lang,
    ) {
    }

    /**
     * Validate the form body. Returns the entry, or the name of the first
     * field that failed, so the form can point at it.
     *
     * @param array<string, mixed> $body
     */
    public static function fromInput(array $body): self|string
    {
        $name = trim((string) ($body['name'] ?? ''));
        if (mb_strlen($name) < 2 || mb_strlen($name) > 200) {
            return 'name';
        }
        $email = strtolower(trim((string) ($body['email'] ?? '')));
        if (mb_strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return 'email';
        }
        $skills = trim((string) ($body['skills'] ?? ''));
        if (mb_strlen($skills) < 2 || mb_strlen($skills) > 1000) {
            return 'skills';
        }
        $workMode = self::optional($body['work_mode'] ?? null, 20);
        if ($workMode !== null && !in_array($workMode, self::WORK_MODES, true)) {
            return 'work_mode';
        }
        $phone = self::optional($body['phone'] ?? null, 50);
        if ($phone !== null && preg_match('/^[0-9+()\/ .-]{5,50}$/', $phone) !== 1) {
            return 'phone';
        }
        $links = self::links($body['links'] ?? []);
        if ($links === null) {
            return 'links';
        }
        // Only a literal `true` counts: a checkbox that was never ticked must
        // not become consent through a truthy string.
        if (($body['consent'] ?? null) !== true) {
            return 'consent';
        }

        return new self(
            $name,
            $email,
            $phone,
            self::optional($body['location'] ?? null, 200),
            $workMode,
            $skills,
            self::optional($body['message'] ?? null, 3000),
            $links,
            ($body['lang'] ?? 'de') === 'en' ? 'en' : 'de',
        );
    }

    /**
     * Profile links: at most {@see MAX_LINKS}, each an absolute http(s) URL.
     * Blank rows are dropped, duplicates kept once. Null means invalid.
     *
     * @return list<string>|null
     */
    private static function links(mixed $raw): ?array
    {
        if (!is_array($raw)) {
            return null;
        }
        $links = [];
        foreach ($raw as $value) {
            $url = trim((string) (is_scalar($value) ? $value : ''));
            if ($url === '') {
                continue;
            }
            if (mb_strlen($url) > self::LINK_MAX_LENGTH || !self::isWebUrl($url)) {
                return null;
            }
            $links[$url] = true;
        }
        $links = array_keys($links);
        return count($links) > self::MAX_LINKS ? null : $links;
    }

    private static function isWebUrl(string $url): bool
    {
        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        return in_array($scheme, ['http', 'https'], true) && (string) parse_url($url, PHP_URL_HOST) !== '';
    }

    private static function optional(mixed $value, int $limit): ?string
    {
        $v = trim((string) (is_scalar($value) ? $value : ''));
        return $v === '' ? null : mb_substr($v, 0, $limit);
    }
}
