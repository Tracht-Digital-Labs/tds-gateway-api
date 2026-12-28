<?php
declare(strict_types=1);

namespace Tds\Ext\SupportTickets\Service;

use Tds\Ext\SupportTickets\Domain\AutoReplyLog;
use Tds\Ext\SupportTickets\Domain\TicketSettings;
use Tds\Frontend\Contract\Mailer;

/**
 * Answers an incoming support mail automatically.
 *
 * Three rules keep it from answering the wrong mail: never another machine
 * ({@see isAutomatic()}), never one of our own addresses, and never a mail that
 * has been lying in the mailbox (the first poll of a mailbox finds its backlog).
 * {@see AutoReplyLog} limits what is left.
 */
final class AutoResponder
{
    public const NEW_TICKET = 'new';
    public const REPLY = 'reply';
    public const REJECTED = 'rejected';

    private const MAX_AGE = 2 * 86400;

    /** @param list<string> $ownAddresses the mailbox first, then every other address of ours */
    public function __construct(
        private readonly Mailer $mailer,
        private readonly TicketSettings $settings,
        private readonly AutoReplyLog $log,
        private readonly AutoReplyText $text,
        private readonly array $ownAddresses,
    ) {
    }

    /**
     * Never throws: the ticket exists by now, and a failed reply must not make
     * the ingest treat its mail as failed.
     *
     * @param array{from:string,from_name?:string,automatic?:bool,sent_at?:?int} $mail
     */
    public function respond(string $kind, array $mail, ?int $ticketId, string $subject): bool
    {
        try {
            if (!self::isAnswerable($mail, $this->ownAddresses, time())
                || !$this->settings->enabled('autoreply_on_' . $kind)
                || !$this->mailer->isConfigured()
                || !$this->log->reserve($mail['from'], $kind, $ticketId)
            ) {
                return false;
            }
            $this->mailer->send($this->text->render(
                $kind,
                $mail['from'],
                $mail['from_name'] ?? '',
                $ticketId,
                $subject,
                $this->mailbox(),
            ));
            return true;
        } catch (\Throwable $e) {
            error_log('[autoreply] not sent: ' . $e->getMessage());
            return false;
        }
    }

    /** Where answers belong. A mailbox user that is no address cannot be one. */
    private function mailbox(): string
    {
        $user = $this->ownAddresses[0] ?? '';
        return filter_var($user, FILTER_VALIDATE_EMAIL) === false ? '' : $user;
    }

    // --- pure helpers (unit-tested) -------------------------------------------

    /**
     * A mail whose origin or age is unknown is not answered.
     *
     * @param array{from:string,automatic?:bool,sent_at?:?int} $mail
     * @param list<string> $ownAddresses
     */
    public static function isAnswerable(array $mail, array $ownAddresses, int $now): bool
    {
        $from = strtolower($mail['from']);
        $sentAt = $mail['sent_at'] ?? null;
        return !($mail['automatic'] ?? true)
            && $sentAt !== null
            && $now - $sentAt <= self::MAX_AGE
            && filter_var($from, FILTER_VALIDATE_EMAIL) !== false
            && !in_array($from, array_map('strtolower', $ownAddresses), true)
            && preg_match('/^(mailer-daemon|postmaster|bounces?|abuse|(no|do-?not|nicht)[-_.]?(reply|antworten))\b/', $from) !== 1;
    }

    /** Whether the header block says a machine wrote this mail (RFC 3834 and its common relatives). */
    public static function isAutomatic(string $rawHeader): bool
    {
        $header = self::unfold($rawHeader);
        return preg_match('/^Auto-Submitted:\s*(?!no\b)\S/mi', $header) === 1
            || preg_match('/^Precedence:\s*(bulk|list|junk|auto_reply)\b/mi', $header) === 1
            || preg_match('/^(List-Id|List-Unsubscribe|X-Autoreply|X-Autorespond|X-Auto-Response-Suppress|Feedback-ID):/mi', $header) === 1
            || preg_match('/^Return-Path:\s*<\s*>/mi', $header) === 1
            || preg_match('/^Content-Type:\s*multipart\/report\b/mi', $header) === 1;
    }

    /** When the mail was sent, or null when it does not say. */
    public static function sentAt(string $rawHeader): ?int
    {
        if (preg_match('/^Date:\s*(.+)$/mi', self::unfold($rawHeader), $m) !== 1) {
            return null;
        }
        $time = strtotime(trim((string) preg_replace('/\([^)]*\)/', '', $m[1])));
        return $time === false ? null : $time;
    }

    private static function unfold(string $rawHeader): string
    {
        return (string) preg_replace('/\r?\n[ \t]+/', ' ', str_replace("\r\n", "\n", $rawHeader));
    }
}
