<?php
declare(strict_types=1);

namespace Tds\CoreFrontendApi\Mail;

use Tds\Frontend\Contract\Email;
use Tds\Frontend\Contract\Mailer;

/** The one place where a mail gets its stored text and the brand frame, before the transport sends it. */
final class BrandedMailer implements Mailer
{
    public function __construct(
        private readonly Mailer $transport,
        private readonly MailTemplates $templates,
    ) {
    }

    public function send(Email $email): void
    {
        $email = $this->templates->apply($email);
        $frame = $this->templates->frame($email->lang);
        $framed = $frame->wrap($email->subject, $email->htmlBody, $email->lang);
        $text = $email->textBody ?? self::plainText($email->htmlBody);
        $this->transport->send(new Email(
            $email->toEmail,
            $email->toName,
            $email->subject,
            $framed,
            $framed === $email->htmlBody ? $email->textBody : $frame->wrapText($text),
            $email->replyTo,
        ));
    }

    public function isConfigured(): bool
    {
        return $this->transport->isConfigured();
    }

    /** For a module that hands over HTML only: a mail without a text part looks like spam to filters. */
    private static function plainText(string $html): string
    {
        $broken = (string) preg_replace(['/<br\s*\/?>/i', '/<\/(p|div|h[1-6]|li|tr|table)>/i'], ["\n", "\n\n"], $html);
        $text = html_entity_decode(strip_tags($broken), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim((string) preg_replace('/\n{3,}/', "\n\n", $text));
    }
}
