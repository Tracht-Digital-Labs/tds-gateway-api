<?php
declare(strict_types=1);

namespace Tds\Ext\SupportTickets\Service;

use Tds\Frontend\Contract\Email;
use Tds\Frontend\Contract\SettingsStore;

/**
 * The wording of the automatic replies: the stored text, else the default.
 * Renders one reply as HTML with a plain-text part.
 */
final class AutoReplyText
{
    /** Settings key => default. `{{ticket}}` becomes the ticket number. */
    public const DEFAULTS = [
        'autoreply_text_new' => "vielen Dank für Ihre Nachricht. Sie hat die Ticketnummer {{ticket}}. "
            . "Wir prüfen Ihr Anliegen und melden uns per E-Mail.\n\n"
            . 'Möchten Sie etwas ergänzen, antworten Sie bitte auf diese E-Mail. '
            . 'Lassen Sie die Ticketnummer dabei im Betreff stehen.',
        'autoreply_text_reply' => 'Ihre Antwort ist angekommen und liegt bei Ihrem Ticket {{ticket}}. '
            . 'Wir melden uns, sobald wir sie bearbeitet haben.',
        'autoreply_text_rejected' => "Ihre E-Mail ist angekommen, wir konnten daraus aber kein Ticket anlegen: "
            . "Ihre Absenderadresse ist dafür nicht freigeschaltet.\n\n"
            . 'Bitte schreiben Sie von der Adresse, die bei uns hinterlegt ist, '
            . 'oder wenden Sie sich an Ihren Ansprechpartner.',
        'autoreply_signature' => "Mit freundlichen Grüßen\nTracht Digital Solutions",
    ];

    private const SUBJECTS = [
        'reply' => 'Ihre Antwort ist angekommen',
        'rejected' => 'Ihre E-Mail an unseren Support',
    ];

    public function __construct(private readonly ?SettingsStore $store)
    {
    }

    /** @return array<string,string> The text in use for every key. */
    public function all(): array
    {
        $out = [];
        foreach (self::DEFAULTS as $key => $default) {
            try {
                $stored = trim((string) $this->store?->get(ImapConfig::NAMESPACE, $key));
            } catch (\Throwable) {
                $stored = '';
            }
            $out[$key] = $stored !== '' ? $stored : $default;
        }
        return $out;
    }

    public function render(
        string $kind,
        string $to,
        string $senderName,
        ?int $ticketId,
        string $ticketSubject,
        string $replyTo,
    ): Email {
        $texts = $this->all();
        $number = $ticketId === null ? '' : '#' . $ticketId;
        $name = self::personName($senderName);
        $paragraphs = [
            $name === '' ? 'Guten Tag,' : "Guten Tag {$name},",
            ...self::paragraphs(str_replace('{{ticket}}', $number, $texts['autoreply_text_' . $kind])),
            ...self::paragraphs($texts['autoreply_signature']),
        ];
        $note = 'Diese E-Mail wurde automatisch verschickt.';

        // The number comes first: the ingest reads the first `#<digits>` of a
        // subject, and the sender's own subject may contain one of its own.
        $subject = $ticketId === null
            ? self::SUBJECTS['rejected']
            : "[Ticket {$number}] " . ($kind === 'new' ? self::line($ticketSubject) : self::SUBJECTS[$kind]);

        $html = '<div style="font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.6;color:#1f2430;max-width:36rem">'
            . implode('', array_map(
                static fn (string $p): string => '<p style="margin:0 0 1em">' . nl2br(self::escape($p), false) . '</p>',
                $paragraphs,
            ))
            . '<p style="margin:2em 0 0;font-size:13px;color:#5b6270">' . $note . '</p></div>';

        return new Email($to, $name, $subject, $html, implode("\n\n", [...$paragraphs, $note]) . "\n", $replyTo === '' ? null : $replyTo);
    }

    /**
     * The sender's name for the greeting, or ''. The name and the address of a
     * mail can both be invented, so a greeting must not carry a third party a
     * message: only something that looks like a name is used.
     */
    public static function personName(string $raw): string
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', trim($raw, " \t\"'")));
        return preg_match("/^\p{L}[\p{L}\p{M}'’. -]{1,59}$/u", $name) === 1 && !preg_match('/\.\p{L}{2,}/u', $name) ? $name : '';
    }

    /** @return list<string> */
    private static function paragraphs(string $text): array
    {
        $parts = preg_split('/\n{2,}/', str_replace("\r\n", "\n", trim($text))) ?: [];
        return array_values(array_filter(array_map('trim', $parts), static fn (string $p): bool => $p !== ''));
    }

    private static function line(string $text): string
    {
        return mb_substr(trim((string) preg_replace('/[\p{C}\s]+/u', ' ', $text)), 0, 150);
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    }
}
