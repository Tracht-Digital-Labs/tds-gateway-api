<?php
declare(strict_types=1);

namespace Tds\Ext\BlogCms\Domain;

use PDO;

/** The images of a blog's articles (`blog_media`). */
final class MediaRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Newest first, each with the slugs of the articles that show it: as the
     * cover or in the text. The image's key in either field is the reference.
     *
     * @return list<array<string,mixed>>
     */
    public function all(int $blogId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT media_key, filename, alt, ai_generated, mime_type, width, height, size_bytes, created_at
             FROM blog_media WHERE blog_id = :b ORDER BY id DESC'
        );
        $stmt->execute([':b' => $blogId]);
        $media = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $used = $this->pdo->prepare(
            "SELECT m.media_key, p.slug FROM blog_media m
             JOIN blog_post p ON p.blog_id = m.blog_id
              AND (INSTR(p.body, m.media_key) > 0 OR INSTR(COALESCE(p.cover_hint, ''), m.media_key) > 0)
             WHERE m.blog_id = :b GROUP BY m.media_key, p.slug"
        );
        $used->execute([':b' => $blogId]);
        $slugs = [];
        foreach ($used->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $slugs[(string) $row['media_key']][] = (string) $row['slug'];
        }
        return array_map(static fn (array $m): array => $m + ['used_in' => $slugs[$m['media_key']] ?? []], $media);
    }

    /** @return list<string> the slugs of the articles that show this image */
    public function usedIn(int $blogId, string $key): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT DISTINCT slug FROM blog_post WHERE blog_id = :b
              AND (INSTR(body, :k1) > 0 OR INSTR(COALESCE(cover_hint, ''), :k2) > 0) ORDER BY slug"
        );
        $stmt->execute([':b' => $blogId, ':k1' => $key, ':k2' => $key]);
        return array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /** @param array{mime:string,width:int,height:int} $image */
    public function create(int $blogId, string $key, string $filename, string $alt, array $image, string $bytes): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO blog_media (blog_id, media_key, filename, alt, mime_type, width, height, size_bytes, content)
             VALUES (:b, :k, :f, :a, :m, :w, :h, :s, :c)'
        );
        $stmt->bindValue(':b', $blogId, PDO::PARAM_INT);
        $stmt->bindValue(':k', $key);
        $stmt->bindValue(':f', $filename);
        $stmt->bindValue(':a', $alt);
        $stmt->bindValue(':m', $image['mime']);
        $stmt->bindValue(':w', $image['width'], PDO::PARAM_INT);
        $stmt->bindValue(':h', $image['height'], PDO::PARAM_INT);
        $stmt->bindValue(':s', strlen($bytes), PDO::PARAM_INT);
        $stmt->bindValue(':c', $bytes, PDO::PARAM_LOB);
        $stmt->execute();
    }

    public function exists(int $blogId, string $key): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM blog_media WHERE blog_id = :b AND media_key = :k');
        $stmt->execute([':b' => $blogId, ':k' => $key]);
        return $stmt->fetchColumn() !== false;
    }

    /** Null leaves a value as it is. */
    public function describe(int $blogId, string $key, ?string $alt, ?bool $aiGenerated): void
    {
        $this->pdo->prepare(
            'UPDATE blog_media SET alt = COALESCE(:a, alt), ai_generated = COALESCE(:ai, ai_generated)
             WHERE blog_id = :b AND media_key = :k'
        )->execute([':a' => $alt, ':ai' => $aiGenerated === null ? null : (int) $aiGenerated, ':b' => $blogId, ':k' => $key]);
    }

    /** @return list<string> the keys of the images marked as made with AI */
    public function aiKeys(int $blogId): array
    {
        $stmt = $this->pdo->prepare('SELECT media_key FROM blog_media WHERE blog_id = :b AND ai_generated = 1');
        $stmt->execute([':b' => $blogId]);
        return array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    public function delete(int $blogId, string $key): bool
    {
        $stmt = $this->pdo->prepare('DELETE FROM blog_media WHERE blog_id = :b AND media_key = :k');
        $stmt->execute([':b' => $blogId, ':k' => $key]);
        return $stmt->rowCount() > 0;
    }

    /** @return array{mime_type:string,content:string}|null */
    public function file(string $key): ?array
    {
        $stmt = $this->pdo->prepare('SELECT mime_type, content FROM blog_media WHERE media_key = :k');
        $stmt->execute([':k' => $key]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : ['mime_type' => (string) $row['mime_type'], 'content' => (string) $row['content']];
    }
}
