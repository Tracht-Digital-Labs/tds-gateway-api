<?php
declare(strict_types=1);

namespace Tds\CoreFrontendApi\Service;

use Tds\CoreFrontendApi\Mail\CoreMailTemplates;
use Tds\Frontend\Contract\Email;
use Tds\Frontend\Contract\MailTemplateRenderer;

/**
 * The forgotten-password mail, sent on behalf of tds-auth-api
 * (`POST /internal/mail/password-reset`). auth-api issues the token and builds
 * the link; this service owns SMTP, so it renders and sends.
 *
 * The caller holds the service token, but the route is still reachable from
 * the internet, so the payload is checked as if it were not trusted: a valid
 * recipient, and a link that is https (http only for localhost) — a leaked
 * token must not turn the mailer into a relay for arbitrary links.
 */
final class PasswordResetMail
{
    /**
     * @param array<string,mixed> $body
     * @return Email|null null when the payload is not acceptable
     */
    public static function fromPayload(array $body): ?Email
    {
        $to = trim((string) ($body['email'] ?? ''));
        $link = trim((string) ($body['link'] ?? ''));
        $name = trim((string) ($body['name'] ?? ''));
        $lang = ($body['lang'] ?? '') === 'en' ? 'en' : 'de';

        if (filter_var($to, FILTER_VALIDATE_EMAIL) === false || !self::acceptableLink($link)) {
            return null;
        }

        return Email::fromTemplate(CoreMailTemplates::passwordReset($lang), $to, $name, [
            'greeting' => self::greeting($name, $lang),
            'link' => $link,
            'minutes' => max(1, (int) ($body['validMinutes'] ?? 60)),
        ]);
    }

    /** The greeting with or without a name. Shared by every mail sent on auth-api's behalf. */
    public static function greeting(string $name, string $lang): string
    {
        $word = $lang === 'en' ? 'Hello' : 'Hallo';
        return $name === '' ? "{$word}," : "{$word} {$name},";
    }

    /** https, or http on localhost only. Shared by every mail sent on auth-api's behalf. */
    public static function acceptableLink(string $link): bool
    {
        // The renderer's own rule: it leaves out a button whose address it refuses.
        return MailTemplateRenderer::isSafeUrl($link) && !str_starts_with($link, 'mailto:');
    }

    /** Constant-time bearer check; an empty configured token accepts nothing. */
    public static function authorized(string $authorizationHeader, string $serviceToken): bool
    {
        if ($serviceToken === '' || !str_starts_with($authorizationHeader, 'Bearer ')) {
            return false;
        }
        return hash_equals($serviceToken, substr($authorizationHeader, 7));
    }
}
