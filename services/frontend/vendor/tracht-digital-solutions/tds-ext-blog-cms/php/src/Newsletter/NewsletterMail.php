<?php
declare(strict_types=1);

namespace Tds\Ext\BlogCms\Newsletter;

use Tds\Frontend\Contract\Email;
use Tds\Frontend\Contract\MailPlaceholder;
use Tds\Frontend\Contract\MailTemplate;

/**
 * The two mails of the newsletter. The confirmation is a template an admin can
 * change in the panel; an issue is written by an editor, and everything it
 * contributes is text and gets escaped here. The base's Mailer adds logo and footer.
 *
 * Tokens travel in the URL fragment: a browser never sends it to a server, so
 * they reach neither the blog's page cache nor an access log.
 */
final class NewsletterMail
{
    private const PAGE = ['de' => '/newsletter', 'en' => '/en/newsletter'];

    /** tds-shared's `--color-accent`; a mail cannot read the design tokens. */
    private const ACCENT = '#820933';

    private const COPY = [
        'de' => [
            'reason' => 'Sie bekommen diese E-Mail, weil Sie den Newsletter von %s abonniert haben.',
            'unsubscribe' => 'Newsletter abbestellen',
        ],
        'en' => [
            'reason' => 'You are receiving this email because you subscribed to the newsletter of %s.',
            'unsubscribe' => 'Unsubscribe from the newsletter',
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
        return Email::fromTemplate(self::confirmationTemplate($lang), $to, '', [
            'blog' => $this->host,
            'link' => $this->pageUrl($lang, 'confirm', $confirmToken),
            'unsubscribe' => $this->pageUrl($lang, 'unsubscribe', $unsubscribeToken),
        ]);
    }

    public static function confirmationTemplate(string $lang): MailTemplate
    {
        $placeholders = [
            new MailPlaceholder('blog', 'Adresse des Blogs', 'blog.tracht-digital.de'),
            new MailPlaceholder('link', 'Adresse hinter dem Knopf', 'https://blog.tracht-digital.de' . self::PAGE[$lang] . '#confirm=beispiel'),
            new MailPlaceholder('unsubscribe', 'Adresse zum Abbestellen', 'https://blog.tracht-digital.de' . self::PAGE[$lang] . '#unsubscribe=beispiel'),
        ];
        if ($lang === 'en') {
            return new MailTemplate(
                'blog-cms:newsletter-confirm-en',
                'Newsletter-Anmeldung bestätigen (Englisch)',
                'Geht an Leser der englischen Seiten, die sich für den Newsletter anmelden.',
                'Please confirm your newsletter subscription',
                "This address was entered for the newsletter of {{blog}}. Please confirm your subscription within 48 hours.\n\n{{button}}\n\n"
                    . "If you did not sign up, you can ignore this email. Without your confirmation we will not send you the newsletter, and we will delete your address.\n\n"
                    . '[Unsubscribe from the newsletter]({{unsubscribe}})',
                $placeholders,
                'Confirm your newsletter subscription',
                'Confirm subscription',
                'link',
                'en',
            );
        }
        return new MailTemplate(
            'blog-cms:newsletter-confirm',
            'Newsletter-Anmeldung bestätigen',
            'Geht an Leser, die sich für den Newsletter anmelden. Erst nach dem Klick auf den Knopf bekommen sie ihn.',
            'Bitte bestätigen Sie Ihre Newsletter-Anmeldung',
            "Sie haben diese Adresse für den Newsletter von {{blog}} angemeldet. Bitte bestätigen Sie die Anmeldung innerhalb von 48 Stunden.\n\n{{button}}\n\n"
                . "Sie haben sich nicht angemeldet? Dann ignorieren Sie diese E-Mail. Ohne Bestätigung bekommen Sie keinen Newsletter und die Adresse wird gelöscht.\n\n"
                . '[Newsletter abbestellen]({{unsubscribe}})',
            $placeholders,
            'Newsletter-Anmeldung bestätigen',
            'Anmeldung bestätigen',
            'link',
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
        string $reason,
        string $unsubscribeToken,
    ): Email {
        $t = self::COPY[$lang];
        $unsubscribe = $this->pageUrl($lang, 'unsubscribe', $unsubscribeToken);
        $small = 'margin:0 0 8px;font-size:13px;line-height:1.5;color:#595959';
        $body = '<h1 style="margin:0 0 20px;font-size:24px;line-height:1.25">' . self::e($subject) . '</h1>'
            . $html
            . '<hr style="margin:32px 0 16px;border:0;border-top:1px solid #d0d0d0">'
            . "<p style=\"{$small}\">" . self::e($reason) . '</p>'
            . "<p style=\"{$small}\"><a href=\"" . self::e($unsubscribe) . '" style="color:#595959">' . self::e($t['unsubscribe']) . '</a></p>';
        return new Email($to, '', $subject, $body, "{$text}\n\n{$reason}\n{$t['unsubscribe']}: {$unsubscribe}\n", lang: $lang);
    }

    private static function paragraph(string $text): string
    {
        return '<p style="margin:0 0 16px;line-height:1.6">' . nl2br(self::e($text), false) . '</p>';
    }

    private static function e(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
