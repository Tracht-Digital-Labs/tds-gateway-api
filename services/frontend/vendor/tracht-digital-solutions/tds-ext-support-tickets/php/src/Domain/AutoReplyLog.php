<?php
declare(strict_types=1);

namespace Tds\Ext\SupportTickets\Domain;

use PDO;

/** Which automatic replies went out, and whether another one may. */
final class AutoReplyLog
{
    /** Automatic replies one address gets within a day, whatever it sends. */
    private const PER_DAY = 5;

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Book a reply, or refuse it. Every new ticket is confirmed; a ticket's
     * conversation once a day; a sender without permission once a week.
     *
     * Booked before the mail is sent: a reply that is booked but fails costs one
     * mail, one that is sent but not booked could repeat without end.
     */
    public function reserve(string $recipient, string $kind, ?int $ticketId): bool
    {
        if ($this->count('recipient = :r AND sent_at > NOW() - INTERVAL 1 DAY', [':r' => $recipient]) >= self::PER_DAY) {
            return false;
        }
        $repeated = match ($kind) {
            'reply' => $this->count(
                "recipient = :r AND ticket_id = :t AND sent_at > NOW() - INTERVAL 1 DAY",
                [':r' => $recipient, ':t' => $ticketId],
            ) > 0,
            'rejected' => $this->count(
                "recipient = :r AND kind = 'rejected' AND sent_at > NOW() - INTERVAL 7 DAY",
                [':r' => $recipient],
            ) > 0,
            default => false,
        };
        if ($repeated) {
            return false;
        }
        $this->pdo->prepare(
            'INSERT INTO ticket_autoreply (recipient, kind, ticket_id) VALUES (:r, :k, :t)'
        )->execute([':r' => $recipient, ':k' => $kind, ':t' => $ticketId]);
        // Nothing older than the longest window is ever read again.
        $this->pdo->exec('DELETE FROM ticket_autoreply WHERE sent_at < NOW() - INTERVAL 30 DAY');
        return true;
    }

    /** @param array<string,mixed> $params */
    private function count(string $where, array $params): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM ticket_autoreply WHERE ' . $where);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }
}
