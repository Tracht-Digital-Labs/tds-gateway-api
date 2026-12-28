<?php
declare(strict_types=1);

namespace Tds\Ext\Tools\Domain;

use PDO;
use PDOException;

/**
 * Digital business cards from the premium card tool. One card per account,
 * every write scoped to its owner; the only read across owners is
 * `findPublished()`, which the public route filters again by the owner's
 * subscription before anything leaves the server.
 */
final class CardPageRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array{slug:string,published:bool,data:array<string,mixed>,updated_at:string}|null */
    public function findFor(int $userId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT slug, published, data, updated_at FROM tools_card_page WHERE app_user_id = :uid');
        $stmt->execute([':uid' => $userId]);
        $r = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($r === false) {
            return null;
        }
        return [
            'slug' => (string) $r['slug'],
            'published' => (bool) $r['published'],
            'data' => (array) json_decode((string) $r['data'], true),
            'updated_at' => (string) $r['updated_at'],
        ];
    }

    /**
     * A published card by its address, with what the route needs to decide
     * whether its owner may still show it. Never handed out as is.
     *
     * @return array{app_user_id:int,owner_is_admin:bool,slug:string,data:array<string,mixed>,updated_at:string}|null
     */
    public function findPublished(string $slug): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT app_user_id, owner_is_admin, slug, data, updated_at FROM tools_card_page WHERE slug = :slug AND published = 1',
        );
        $stmt->execute([':slug' => $slug]);
        $r = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($r === false) {
            return null;
        }
        return [
            'app_user_id' => (int) $r['app_user_id'],
            'owner_is_admin' => (bool) $r['owner_is_admin'],
            'slug' => (string) $r['slug'],
            'data' => (array) json_decode((string) $r['data'], true),
            'updated_at' => (string) $r['updated_at'],
        ];
    }

    /** Whether another account holds the slug; the caller's own card never blocks it. */
    public function slugTaken(string $slug, int $exceptUserId): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM tools_card_page WHERE slug = :slug AND app_user_id <> :uid');
        $stmt->execute([':slug' => $slug, ':uid' => $exceptUserId]);
        return $stmt->fetchColumn() !== false;
    }

    /**
     * Create or update the caller's card. A slug held by another account is
     * refused by the unique index, never overwritten: the insert and the
     * update are plain statements, so two people racing for one address get
     * one card and one `false`.
     *
     * @return bool false if the slug is taken
     */
    public function save(int $userId, string $slug, bool $published, string $json, bool $ownerIsAdmin): bool
    {
        $params = [
            ':uid' => $userId,
            ':slug' => $slug,
            ':published' => $published ? 1 : 0,
            ':admin' => $ownerIsAdmin ? 1 : 0,
            ':data' => $json,
        ];
        try {
            if ($this->exists($userId)) {
                $this->pdo->prepare(
                    'UPDATE tools_card_page SET slug = :slug, published = :published, owner_is_admin = :admin, data = :data, updated_at = CURRENT_TIMESTAMP
                     WHERE app_user_id = :uid',
                )->execute($params);
            } else {
                $this->pdo->prepare(
                    'INSERT INTO tools_card_page (app_user_id, slug, published, owner_is_admin, data) VALUES (:uid, :slug, :published, :admin, :data)',
                )->execute($params);
            }
        } catch (PDOException $e) {
            // SQLSTATE 23000: integrity constraint, here the unique slug.
            if ((string) $e->getCode() === '23000') {
                return false;
            }
            throw $e;
        }
        return true;
    }

    public function delete(int $userId): bool
    {
        $stmt = $this->pdo->prepare('DELETE FROM tools_card_page WHERE app_user_id = :uid');
        $stmt->execute([':uid' => $userId]);
        return $stmt->rowCount() > 0;
    }

    private function exists(int $userId): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM tools_card_page WHERE app_user_id = :uid');
        $stmt->execute([':uid' => $userId]);
        return $stmt->fetchColumn() !== false;
    }
}
