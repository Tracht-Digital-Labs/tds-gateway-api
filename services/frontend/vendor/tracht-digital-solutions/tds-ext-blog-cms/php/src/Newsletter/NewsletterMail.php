<?php
declare(strict_types=1);

namespace Tds\Ext\BlogCms\Newsletter;

use Tds\Frontend\Contract\Email;

/**
 * The two mails of the newsletter, as HTML with a plain-text twin. Everything
 * an editor or a post contributes is text and gets escaped here.
 *
 * Tokens travel in the URL fragment: a browser never sends it to a server, so
 * they reach neither the blog's page cache nor an access log.
 */
final class NewsletterMail
{
    private const PAGE = ['de' => '/newsletter', 'en' => '/en/newsletter'];
    private const IMPRINT_URL = 'https://tracht-digital.de/legal/impressum';

    /** tds-shared's `--color-accent`; a mail cannot read the design tokens. */
    private const ACCENT = '#820933';

    private const COPY = [
        'de' => [
            'confirmSubject' => 'Bitte bestätigen Sie Ihre Newsletter-Anmeldung',
            'confirmIntro' => 'Sie haben diese Adresse für den Newsletter von %s angemeldet. Bitte bestätigen Sie die Anmeldung innerhalb von 48 Stunden:',
            'confirmAction' => 'Anmeldung bestätigen',
            'confirmIgnore' => 'Sie haben sich nicht angemeldet? Dann ignorieren Sie diese E-Mail. Ohne Bestätigung bekommen Sie keinen Newsletter und die Adresse wird gelöscht.',
            'reason' => 'Sie bekommen diese E-Mail, weil Sie den Newsletter von %s abonniert haben.',
            'unsubscribe' => 'Newsletter abbestellen',
            'imprint' => 'Impressum',
        ],
        'en' => [
            'confirmSubject' => 'Please confirm your newsletter signup',
            'confirmIntro' => 'You signed up this address for the newsletter of %s. Please confirm the signup within 48 hours:',
            'confirmAction' => 'Confirm signup',
            'confirmIgnore' => 'You did not sign up? Then ignore this email. Without a confirmation you get no newsletter and the address is deleted.',
            'reason' => 'You get this email because you subscribed to the newsletter of %s.',
            'unsubscribe' => 'Unsubscribe',
            'imprint' => 'Imprint',
        ],
    ];

    /** What the mails call the blog: its address, which readers know. The registry name is internal. */
    private readonly string $host;

    public function __construct(private readonly string $origin)
    {
        $this->host = (string) parse_url($origin, PHP_URL_HOST);
    }

    public function confirmation(string $to, string $lang, string $confirmToken, string $unsubscribeToken): Email
    {
        $t = self::COPY[$lang];
        $intro = sprintf($t['confirmIntro'], $this->host);
        $link = $this->pageUrl($lang, 'confirm', $confirmToken);
        return $this->email(
            $to,
            $lang,
            $t['confirmSubject'],
            self::paragraph($intro) . self::button($link, $t['confirmAction']) . self::paragraph($t['confirmIgnore']),
            "{$intro}\n\n{$link}\n\n{$t['confirmIgnore']}",
            null,
            $unsubscribeToken,
        );
    }

    /** @param list<array{title:string,excerpt:string,url:string}> $posts */
    public function issue(
        string $to,
        string $lang,
        string $subject,
        string $intro,
        array $posts,
        string $unsubscribeToken,
    ): Email {
        $t = self::COPY[$lang];
        $html = '';
        $text = [];
        foreach (preg_split('/\R{2,}/', trim($intro)) ?: [] as $block) {
            if ($block !== '') {
                $html .= self::paragraph($block);
                $text[] = $block;
            }
        }
        foreach ($posts as $post) {
            $html .= '<h2 style="margin:28px 0 8px;font-size:19px;line-height:1.3"><a href="' . self::e($post['url'])
                . '" style="color:' . self::ACCENT . '">' . self::e($post['title']) . '</a></h2>'
                . ($post['excerpt'] !== '' ? self::paragraph($post['excerpt']) : '');
            $text[] = implode("\n", array_filter([$post['title'], $post['excerpt'], $post['url']]));
        }
        return $this->email(
            $to,
            $lang,
            $subject,
            $html,
            implode("\n\n", $text),
            sprintf($t['reason'], $this->host),
            $unsubscribeToken,
        );
    }

    public static function postUrl(string $origin, string $lang, string $slug): string
    {
        return $origin . ($lang === 'en' ? '/en/' : '/') . $slug;
    }

    private function pageUrl(string $lang, string $action, string $token): string
    {
        return $this->origin . self::PAGE[$lang] . "#{$action}={$token}";
    }

    private function email(
        string $to,
        string $lang,
        string $subject,
        string $html,
        string $text,
        ?string $reason,
        string $unsubscribeToken,
    ): Email {
        $t = self::COPY[$lang];
        $unsubscribe = $this->pageUrl($lang, 'unsubscribe', $unsubscribeToken);
        $small = 'margin:0 0 8px;font-size:13px;line-height:1.5;color:#595959';
        $body = '<!DOCTYPE html><html lang="' . $lang . '"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width"><title>' . self::e($subject) . '</title></head>'
            . '<body style="margin:0;background:#ffffff;color:#1c1c1c;font-family:Arial,sans-serif;font-size:16px">'
            . '<div style="max-width:600px;margin:0 auto;padding:24px">'
            . '<h1 style="margin:0 0 20px;font-size:24px;line-height:1.25">' . self::e($subject) . '</h1>'
            . $html
            . '<hr style="margin:32px 0 16px;border:0;border-top:1px solid #d0d0d0">'
            . ($reason !== null ? "<p style=\"{$small}\">" . self::e($reason) . '</p>' : '')
            . "<p style=\"{$small}\"><a href=\"" . self::e($unsubscribe) . '" style="color:#595959">' . self::e($t['unsubscribe']) . '</a></p>'
            . "<p style=\"{$small}\">Tracht Digital Solutions, <a href=\"" . self::IMPRINT_URL . '" style="color:#595959">'
            . self::e($t['imprint']) . '</a></p></div></body></html>';
        $footer = array_filter([
            $reason,
            "{$t['unsubscribe']}: {$unsubscribe}",
            "Tracht Digital Solutions, {$t['imprint']}: " . self::IMPRINT_URL,
        ]);
        return new Email($to, '', $subject, $body, "{$text}\n\n-- \n" . implode("\n", $footer) . "\n");
    }

    private static function paragraph(string $text): string
    {
        return '<p style="margin:0 0 16px;line-height:1.6">' . nl2br(self::e($text), false) . '</p>';
    }

    private static function button(string $url, string $label): string
    {
        return '<p style="margin:24px 0"><a href="' . self::e($url) . '" style="display:inline-block;padding:12px 20px;'
            . 'background:' . self::ACCENT . ';color:#ffffff;text-decoration:none">' . self::e($label) . '</a></p>';
    }

    private static function e(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
