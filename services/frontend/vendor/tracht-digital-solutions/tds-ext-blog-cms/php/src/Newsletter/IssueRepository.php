<?php
declare(strict_types=1);

namespace Tds\Ext\BlogCms\Newsletter;

use PDO;

/**
 * Newsletter issues and their deliveries.
 *
 * Issue status: draft → sending → sent. Delivery status: queued → sending →
 * sent | failed | unclear. `failed` means the mail server refused the mail, so
 * it may be queued again. `unclear` means the request died between claiming
 * and recording the result; the mail may have gone out, so it is never retried.
 */
final class IssueRepository
{
    private const COUNTED = ['queued', 'sending', 'sent', 'failed', 'unclear'];

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return list<array<string,mixed>> */
    public function list(int $blogId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM blog_newsletter_issue WHERE blog_id = :b ORDER BY id DESC LIMIT 100');
        $stmt->execute([':b' => $blogId]);
        $issues = array_map([self::class, 'shape'], $stmt->fetchAll(PDO::FETCH_ASSOC));

        $stmt = $this->pdo->prepare(
            'SELECT d.issue_id, d.status, COUNT(*) AS n FROM blog_newsletter_delivery d
             JOIN blog_newsletter_issue i ON i.id = d.issue_id
             WHERE i.blog_id = :b AND (d.status <> \'queued\' OR d.subscriber_id IS NOT NULL)
             GROUP BY d.issue_id, d.status'
        );
        $stmt->execute([':b' => $blogId]);
        $counts = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $counts[(int) $row['issue_id']][(string) $row['status']] = (int) $row['n'];
        }
        return array_map(
            static fn (array $i): array => $i + ['deliveries' => ($counts[$i['id']] ?? []) + array_fill_keys(self::COUNTED, 0)],
            $issues,
        );
    }

    /** @return array<string,mixed>|null */
    public function find(int $blogId, int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM blog_newsletter_issue WHERE blog_id = :b AND id = :id');
        $stmt->execute([':b' => $blogId, ':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : self::shape($row);
    }

    /** @param array{lang:string,subject:string,intro:string,post_slugs:list<string>} $data */
    public function create(int $blogId, array $data, string $now): int
    {
        $this->pdo->prepare(
            'INSERT INTO blog_newsletter_issue (blog_id, lang, subject, intro, post_slugs, created_at)
             VALUES (:b, :l, :s, :i, :p, :c)'
        )->execute([':b' => $blogId, ':c' => $now] + self::columns($data));
        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Only a draft can change; a started issue is what people received.
     *
     * @param array{lang:string,subject:string,intro:string,post_slugs:list<string>} $data
     */
    public function update(int $id, array $data): void
    {
        $this->pdo->prepare(
            "UPDATE blog_newsletter_issue SET lang = :l, subject = :s, intro = :i, post_slugs = :p
             WHERE id = :id AND status = 'draft'"
        )->execute([':id' => $id] + self::columns($data));
    }

    public function deleteDraft(int $id): bool
    {
        $stmt = $this->pdo->prepare("DELETE FROM blog_newsletter_issue WHERE id = :id AND status = 'draft'");
        $stmt->execute([':id' => $id]);
        return $stmt->rowCount() > 0;
    }

    /**
     * Freeze the content and queue every confirmed subscriber of the issue's
     * language. Returns the number queued, or null when somebody else already
     * started the issue. With nobody to send to, the issue stays a draft.
     *
     * @param list<array{title:string,excerpt:string,url:string}> $posts
     */
    public function start(int $id, array $posts, string $now): ?int
    {
        $this->pdo->beginTransaction();
        try {
            $claim = $this->pdo->prepare(
                "UPDATE blog_newsletter_issue SET status = 'sending', posts = :p, started_at = :n
                 WHERE id = :id AND status = 'draft'"
            );
            $claim->execute([':p' => json_encode($posts, JSON_THROW_ON_ERROR), ':n' => $now, ':id' => $id]);
            if ($claim->rowCount() === 0) {
                $this->pdo->rollBack();
                return null;
            }
            $queue = $this->pdo->prepare(
                "INSERT INTO blog_newsletter_delivery (issue_id, subscriber_id)
                 SELECT i.id, s.id FROM blog_newsletter_issue i
                 JOIN blog_newsletter_subscriber s ON s.blog_id = i.blog_id AND s.lang = i.lang AND s.status = 'confirmed'
                 WHERE i.id = :id"
            );
            $queue->execute([':id' => $id]);
            $queued = $queue->rowCount();
            $queued > 0 ? $this->pdo->commit() : $this->pdo->rollBack();
            return $queued;
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Take one queued delivery. The UPDATE decides who gets it, so two
     * requests sending the same issue never hold the same recipient.
     *
     * @return array{id:int,email:string,unsubscribe_token:string}|null
     */
    public function claimNext(int $issueId, string $now): ?array
    {
        $claim = bin2hex(random_bytes(16));
        $stmt = $this->pdo->prepare(
            "UPDATE blog_newsletter_delivery SET status = 'sending', claim = :c, claimed_at = :n
             WHERE issue_id = :i AND status = 'queued' AND subscriber_id IS NOT NULL ORDER BY id LIMIT 1"
        );
        $stmt->execute([':c' => $claim, ':n' => $now, ':i' => $issueId]);
        if ($stmt->rowCount() === 0) {
            return null;
        }
        $stmt = $this->pdo->prepare(
            'SELECT d.id, s.email, s.unsubscribe_token FROM blog_newsletter_delivery d
             JOIN blog_newsletter_subscriber s ON s.id = d.subscriber_id WHERE d.claim = :c'
        );
        $stmt->execute([':c' => $claim]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        // Unsubscribed between the two statements: try the next one.
        return $row === false
            ? $this->claimNext($issueId, $now)
            : ['id' => (int) $row['id'], 'email' => (string) $row['email'], 'unsubscribe_token' => (string) $row['unsubscribe_token']];
    }

    public function record(int $deliveryId, bool $sent): void
    {
        $this->pdo->prepare('UPDATE blog_newsletter_delivery SET status = :s WHERE id = :id')
            ->execute([':s' => $sent ? 'sent' : 'failed', ':id' => $deliveryId]);
    }

    /** Claims older than `$before` belong to a request that died. */
    public function releaseStale(int $issueId, string $before): void
    {
        $this->pdo->prepare(
            "UPDATE blog_newsletter_delivery SET status = 'unclear'
             WHERE issue_id = :i AND status = 'sending' AND claimed_at < :t"
        )->execute([':i' => $issueId, ':t' => $before]);
    }

    public function requeueFailed(int $issueId): int
    {
        $stmt = $this->pdo->prepare(
            "UPDATE blog_newsletter_delivery SET status = 'queued', claim = NULL
             WHERE issue_id = :i AND status = 'failed' AND subscriber_id IS NOT NULL"
        );
        $stmt->execute([':i' => $issueId]);
        if ($stmt->rowCount() > 0) {
            $this->pdo->prepare("UPDATE blog_newsletter_issue SET status = 'sending', sent_at = NULL WHERE id = :i")
                ->execute([':i' => $issueId]);
        }
        return $stmt->rowCount();
    }

    /** Deliveries still to come; marks the issue as sent once there are none. */
    public function finishIfDone(int $issueId, string $now): int
    {
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM blog_newsletter_delivery
             WHERE issue_id = :i AND status IN ('queued', 'sending') AND subscriber_id IS NOT NULL"
        );
        $stmt->execute([':i' => $issueId]);
        $open = (int) $stmt->fetchColumn();
        if ($open === 0) {
            $this->pdo->prepare(
                "UPDATE blog_newsletter_issue SET status = 'sent', sent_at = :n WHERE id = :i AND status = 'sending'"
            )->execute([':n' => $now, ':i' => $issueId]);
        }
        return $open;
    }

    /** @param array{lang:string,subject:string,intro:string,post_slugs:list<string>} $data */
    private static function columns(array $data): array
    {
        return [
            ':l' => $data['lang'],
            ':s' => $data['subject'],
            ':i' => $data['intro'],
            ':p' => json_encode($data['post_slugs'], JSON_THROW_ON_ERROR),
        ];
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private static function shape(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'lang' => (string) $row['lang'],
            'subject' => (string) $row['subject'],
            'intro' => (string) $row['intro'],
            'post_slugs' => json_decode((string) $row['post_slugs'], true) ?: [],
            'posts' => $row['posts'] === null ? null : (json_decode((string) $row['posts'], true) ?: []),
            'status' => (string) $row['status'],
            'created_at' => (string) $row['created_at'],
            'started_at' => $row['started_at'],
            'sent_at' => $row['sent_at'],
        ];
    }
}
