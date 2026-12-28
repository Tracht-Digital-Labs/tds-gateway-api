<?php
declare(strict_types=1);

namespace Tds\Ext\FreelancerPool\Domain;

use PDO;

/** Storage for `freelancer_pool_entry`. The IP hash never leaves this class. */
final class PoolRepository
{
    public const STATUSES = ['new', 'contacted', 'archived'];

    private const COLUMNS = 'id, name, email, phone, location, work_mode, skills, message, links, lang,
        status, note, consent_at, consent_version, created_at, updated_at';

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** Times are written as UTC by PHP, so the rate-limit cutoff compares like with like. */
    public function create(PoolEntry $entry, ?string $ipHash): int
    {
        // One placeholder per use: native prepares reject a repeated name.
        $now = gmdate('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare(
            'INSERT INTO freelancer_pool_entry
                (name, email, phone, location, work_mode, skills, message, links, lang,
                 consent_at, consent_version, ip_hash, created_at)
             VALUES (:name, :email, :phone, :location, :mode, :skills, :message, :links, :lang,
                 :consent_at, :consent_version, :ip, :created_at)'
        );
        $stmt->execute([
            ':name' => $entry->name,
            ':email' => $entry->email,
            ':phone' => $entry->phone,
            ':location' => $entry->location,
            ':mode' => $entry->workMode,
            ':skills' => $entry->skills,
            ':message' => $entry->message,
            ':links' => json_encode($entry->links, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            ':lang' => $entry->lang,
            ':consent_at' => $now,
            ':created_at' => $now,
            ':consent_version' => PoolEntry::CONSENT_VERSION,
            ':ip' => $ipHash,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    /** Sign-ups from one hashed IP inside the window, for the rate limit. */
    public function recentFromIp(string $ipHash, int $windowSeconds): int
    {
        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*) FROM freelancer_pool_entry WHERE ip_hash = :h AND created_at >= :cut'
        );
        $stmt->execute([':h' => $ipHash, ':cut' => gmdate('Y-m-d H:i:s', time() - $windowSeconds)]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * Newest first. `$query` searches name, e-mail, skills and location.
     *
     * @return list<array<string, mixed>>
     */
    public function list(?string $status, ?string $query): array
    {
        $where = [];
        $params = [];
        if ($status !== null) {
            $where[] = 'status = :status';
            $params[':status'] = $status;
        }
        if ($query !== null && $query !== '') {
            $where[] = '(name LIKE :q1 OR email LIKE :q2 OR skills LIKE :q3 OR location LIKE :q4)';
            $like = '%' . addcslashes($query, '%_\\') . '%';
            foreach ([':q1', ':q2', ':q3', ':q4'] as $key) {
                $params[$key] = $like;
            }
        }
        $sql = 'SELECT ' . self::COLUMNS . ' FROM freelancer_pool_entry'
            . ($where === [] ? '' : ' WHERE ' . implode(' AND ', $where))
            . ' ORDER BY created_at DESC, id DESC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return array_map([self::class, 'shape'], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    public function exists(int $id): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM freelancer_pool_entry WHERE id = :id');
        $stmt->execute([':id' => $id]);
        return $stmt->fetchColumn() !== false;
    }

    public function update(int $id, ?string $status, ?string $note, bool $setNote): void
    {
        $sets = ['updated_at = :now'];
        $params = [':id' => $id, ':now' => gmdate('Y-m-d H:i:s')];
        if ($status !== null) {
            $sets[] = 'status = :status';
            $params[':status'] = $status;
        }
        if ($setNote) {
            $sets[] = 'note = :note';
            $params[':note'] = $note;
        }
        $this->pdo->prepare('UPDATE freelancer_pool_entry SET ' . implode(', ', $sets) . ' WHERE id = :id')
            ->execute($params);
    }

    /** Erasure on request: the row is gone, not flagged. */
    public function delete(int $id): void
    {
        $this->pdo->prepare('DELETE FROM freelancer_pool_entry WHERE id = :id')->execute([':id' => $id]);
    }

    public function countNew(): int
    {
        return (int) $this->pdo->query("SELECT COUNT(*) FROM freelancer_pool_entry WHERE status = 'new'")
            ->fetchColumn();
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function shape(array $row): array
    {
        $links = json_decode((string) ($row['links'] ?? '[]'), true);
        $row['links'] = is_array($links) ? array_values(array_filter($links, 'is_string')) : [];
        $row['id'] = (int) $row['id'];
        return $row;
    }
}
