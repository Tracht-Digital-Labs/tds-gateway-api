<?php
declare(strict_types=1);

namespace Tds\Ext\BlogCms\Newsletter;

use PDO;

/** The subscriber list of a blog. Leaving the list always deletes the row. */
final class SubscriberRepository
{
    public const STATUSES = ['pending', 'confirmed'];

    /** Rows the panel list returns at most; the search narrows a longer list. */
    public const LIST_LIMIT = 200;

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array<string,mixed>|null */
    public function findByEmail(int $blogId, string $email): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, status, mail_sent_at FROM blog_newsletter_subscriber WHERE blog_id = :b AND email = :e'
        );
        $stmt->execute([':b' => $blogId, ':e' => $email]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Store a pending signup, or renew the confirmation of one that is still
     * pending. The status is never touched on renewal, so a request racing a
     * confirmation cannot undo it.
     *
     * Returns the row's unsubscribe token, which stays the same on renewal.
     */
    public function savePending(
        int $blogId,
        string $email,
        string $lang,
        string $confirmHash,
        string $expiresAt,
        ?string $ipHash,
        string $now,
    ): string {
        $this->pdo->prepare(
            'INSERT INTO blog_newsletter_subscriber
                (blog_id, email, lang, confirm_hash, confirm_expires_at, unsubscribe_token, mail_sent_at, ip_hash, created_at)
             VALUES (:b, :e, :l, :h, :x, :u, :m, :ip, :c)
             ON DUPLICATE KEY UPDATE lang = VALUES(lang), confirm_hash = VALUES(confirm_hash),
                confirm_expires_at = VALUES(confirm_expires_at), mail_sent_at = VALUES(mail_sent_at),
                ip_hash = VALUES(ip_hash)'
        )->execute([
            ':b' => $blogId, ':e' => $email, ':l' => $lang, ':h' => $confirmHash, ':x' => $expiresAt,
            ':u' => bin2hex(random_bytes(24)), ':m' => $now, ':ip' => $ipHash, ':c' => $now,
        ]);
        $stmt = $this->pdo->prepare('SELECT unsubscribe_token FROM blog_newsletter_subscriber WHERE blog_id = :b AND email = :e');
        $stmt->execute([':b' => $blogId, ':e' => $email]);
        return (string) $stmt->fetchColumn();
    }

    /** The confirmation mail did not go out: let the next attempt through at once. */
    public function clearMailSent(string $confirmHash): void
    {
        $this->pdo->prepare('UPDATE blog_newsletter_subscriber SET mail_sent_at = NULL WHERE confirm_hash = :h')
            ->execute([':h' => $confirmHash]);
    }

    /** Confirmation mails requested from one (hashed) address since `$since`. */
    public function mailsFromIp(string $ipHash, string $since): int
    {
        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*) FROM blog_newsletter_subscriber WHERE ip_hash = :ip AND mail_sent_at >= :s'
        );
        $stmt->execute([':ip' => $ipHash, ':s' => $since]);
        return (int) $stmt->fetchColumn();
    }

    /** True when the link is valid. A second click on a used link stays true. */
    public function confirm(string $confirmHash, string $now): bool
    {
        $this->pdo->prepare(
            "UPDATE blog_newsletter_subscriber SET status = 'confirmed', confirmed_at = :c, ip_hash = NULL
             WHERE confirm_hash = :h AND status = 'pending' AND confirm_expires_at >= :n"
        )->execute([':c' => $now, ':h' => $confirmHash, ':n' => $now]);
        $stmt = $this->pdo->prepare(
            "SELECT 1 FROM blog_newsletter_subscriber WHERE confirm_hash = :h AND status = 'confirmed'"
        );
        $stmt->execute([':h' => $confirmHash]);
        return $stmt->fetchColumn() !== false;
    }

    public function unsubscribe(string $token): void
    {
        $this->pdo->prepare('DELETE FROM blog_newsletter_subscriber WHERE unsubscribe_token = :t')
            ->execute([':t' => $token]);
    }

    public function remove(int $blogId, int $id): bool
    {
        $stmt = $this->pdo->prepare('DELETE FROM blog_newsletter_subscriber WHERE blog_id = :b AND id = :id');
        $stmt->execute([':b' => $blogId, ':id' => $id]);
        return $stmt->rowCount() > 0;
    }

    /** Addresses nobody confirmed in time have no basis to be kept. */
    public function purgeExpired(string $now): void
    {
        $this->pdo->prepare(
            "DELETE FROM blog_newsletter_subscriber WHERE status = 'pending' AND confirm_expires_at < :n"
        )->execute([':n' => $now]);
    }

    /** @return array{subscribers:list<array<string,mixed>>,matching:int} */
    public function list(int $blogId, ?string $status, string $search): array
    {
        $where = 'blog_id = :b';
        $params = [':b' => $blogId];
        if ($status !== null) {
            $where .= ' AND status = :s';
            $params[':s'] = $status;
        }
        if ($search !== '') {
            $where .= ' AND email LIKE :q';
            $params[':q'] = '%' . addcslashes($search, '%_\\') . '%';
        }
        $count = $this->pdo->prepare("SELECT COUNT(*) FROM blog_newsletter_subscriber WHERE {$where}");
        $count->execute($params);
        $stmt = $this->pdo->prepare(
            "SELECT id, email, lang, status, created_at, confirmed_at FROM blog_newsletter_subscriber
             WHERE {$where} ORDER BY id DESC LIMIT " . self::LIST_LIMIT
        );
        $stmt->execute($params);
        return ['subscribers' => $stmt->fetchAll(PDO::FETCH_ASSOC), 'matching' => (int) $count->fetchColumn()];
    }

    /** @return array{pending:int,confirmed:int,confirmed_de:int,confirmed_en:int} */
    public function counts(int $blogId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT status, lang, COUNT(*) AS n FROM blog_newsletter_subscriber WHERE blog_id = :b GROUP BY status, lang'
        );
        $stmt->execute([':b' => $blogId]);
        $counts = ['pending' => 0, 'confirmed' => 0, 'confirmed_de' => 0, 'confirmed_en' => 0];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $counts[$row['status']] += (int) $row['n'];
            if ($row['status'] === 'confirmed') {
                $counts['confirmed_' . $row['lang']] += (int) $row['n'];
            }
        }
        return $counts;
    }
}
