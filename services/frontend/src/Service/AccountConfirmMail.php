<?php
declare(strict_types=1);

namespace Tds\CoreFrontendApi\Service;

use Tds\CoreFrontendApi\Mail\CoreMailTemplates;
use Tds\Frontend\Contract\Email;

/**
 * The "confirm your address" mail for a self-registered account, sent on
 * behalf of tds-auth-api (`POST /internal/mail/account-confirm`). auth-api
 * creates the pending account, issues the token and builds the link; this
 * service owns SMTP, so it renders and sends.
 *
 * Same trust rules as PasswordResetMail: the payload is checked as if the
 * service token had leaked — a valid recipient and an https link only.
 */
final class AccountConfirmMail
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

        if (filter_var($to, FILTER_VALIDATE_EMAIL) === false || !PasswordResetMail::acceptableLink($link)) {
            return null;
        }

        return Email::fromTemplate(CoreMailTemplates::accountConfirm($lang), $to, $name, [
            'greeting' => PasswordResetMail::greeting($name, $lang),
            'link' => $link,
            'hours' => max(1, (int) ($body['validHours'] ?? 24)),
        ]);
    }
}
