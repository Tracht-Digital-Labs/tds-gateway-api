<?php
declare(strict_types=1);

namespace Tds\CoreFrontendApi\Mail;

use Tds\Frontend\Contract\MailPlaceholder;
use Tds\Frontend\Contract\MailTemplate;

/** The base's own mails: the two account mails sent for tds-auth-api, and the SMTP test. */
final class CoreMailTemplates
{
    /** @return array<string,MailTemplate> by id */
    public static function all(): array
    {
        $templates = [
            self::passwordReset('de'),
            self::passwordReset('en'),
            self::accountConfirm('de'),
            self::accountConfirm('en'),
            self::test(),
        ];
        return array_column(array_map(static fn (MailTemplate $t): array => [$t->id, $t], $templates), 1, 0);
    }

    public static function passwordReset(string $lang): MailTemplate
    {
        $minutes = new MailPlaceholder('minutes', 'Gültigkeit des Links in Minuten', '60');
        if ($lang === 'en') {
            return new MailTemplate(
                'core:password-reset-en',
                'Passwort zurücksetzen (Englisch)',
                'Geht an Benutzer der englischen Anmeldeseite, die ein neues Passwort anfordern.',
                'Reset your password',
                "{{greeting}}\n\nWe received a request to set a new password for your Tracht Digital Solutions account.\n\n{{button}}\n\n"
                    . 'The link works once and expires after {{minutes}} minutes. If you did not make this request, you can ignore this email. Your password will not change.',
                [self::greeting('Hello Erika Muster,'), $minutes, self::link('https://auth.tracht-digital.de/passwort-vergessen?token=beispiel&lang=en')],
                'Reset your password',
                'Set a new password',
                'link',
                'en',
            );
        }
        return new MailTemplate(
            'core:password-reset',
            'Passwort zurücksetzen',
            'Geht an Benutzer, die auf der Anmeldeseite ein neues Passwort anfordern.',
            'Passwort zurücksetzen',
            "{{greeting}}\n\nfür das Konto bei Tracht Digital Solutions wurde ein neues Passwort angefordert.\n\n{{button}}\n\n"
                . 'Der Link gilt einmal und {{minutes}} Minuten lang. Wer die Anfrage nicht gestellt hat, kann diese Mail ignorieren, das Passwort bleibt unverändert.',
            [self::greeting('Hallo Erika Muster,'), $minutes, self::link('https://auth.tracht-digital.de/passwort-vergessen?token=beispiel')],
            'Passwort zurücksetzen',
            'Neues Passwort festlegen',
            'link',
        );
    }

    public static function accountConfirm(string $lang): MailTemplate
    {
        $hours = new MailPlaceholder('hours', 'Gültigkeit des Links in Stunden', '24');
        if ($lang === 'en') {
            return new MailTemplate(
                'core:account-confirm-en',
                'Konto bestätigen (Englisch)',
                'Geht an die Adresse, mit der sich jemand auf der englischen Seite registriert.',
                'Confirm your email address',
                "{{greeting}}\n\nAn account at Tracht Digital Solutions was created with this email address. Please confirm the address to activate the account.\n\n{{button}}\n\n"
                    . 'The link works once and expires after {{hours}} hours. If you did not create this account, you can ignore this email. The account will not be activated.',
                [self::greeting('Hello Erika Muster,'), $hours, self::link('https://auth.tracht-digital.de/konto-bestaetigen?token=beispiel&lang=en')],
                'Confirm your email address',
                'Confirm email address',
                'link',
                'en',
            );
        }
        return new MailTemplate(
            'core:account-confirm',
            'Konto bestätigen',
            'Geht an die Adresse, mit der sich jemand selbst registriert.',
            'Konto bestätigen',
            "{{greeting}}\n\nmit dieser Adresse wurde ein Konto bei Tracht Digital Solutions angelegt.\n\n{{button}}\n\n"
                . 'Der Link gilt einmal und {{hours}} Stunden lang. Wer sich nicht registriert hat, kann diese Mail ignorieren, das Konto wird dann nie aktiv.',
            [self::greeting('Hallo Erika Muster,'), $hours, self::link('https://auth.tracht-digital.de/konto-bestaetigen?token=beispiel')],
            'Konto bestätigen',
            'Adresse bestätigen',
            'link',
        );
    }

    public static function test(): MailTemplate
    {
        return new MailTemplate(
            'core:test',
            'Testmail',
            'Geht hinaus, wenn unter „E-Mail (SMTP)“ eine Testmail verschickt wird.',
            'Testmail aus dem Verwaltungsbereich',
            "Diese Testmail bestätigt, dass der E-Mail-Versand funktioniert.\n\n"
                . "> **Absender:** {{sender}}\n> **Quelle der Konfiguration:** {{source}}",
            [
                new MailPlaceholder('sender', 'Absender', 'Tracht Digital Solutions <no-reply@tracht-digital.de>'),
                new MailPlaceholder('source', 'Woher die SMTP-Daten kommen', 'db'),
            ],
            'Der E-Mail-Versand funktioniert',
        );
    }

    /** One value, because a mail without a name still needs a greeting. */
    private static function greeting(string $sample): MailPlaceholder
    {
        return new MailPlaceholder('greeting', 'Anrede, mit Namen wenn bekannt', $sample);
    }

    private static function link(string $sample): MailPlaceholder
    {
        return new MailPlaceholder('link', 'Adresse hinter dem Knopf', $sample);
    }
}
