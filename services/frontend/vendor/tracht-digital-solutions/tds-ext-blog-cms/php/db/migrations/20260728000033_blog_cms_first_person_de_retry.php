<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Applies {@see BlogCmsFirstPersonDe::PAIRS} again (2026-12-08). After the
 * 20260728000032 deploy the eleven sentences were still live and no
 * `updated_at` had moved, so that migration never wrote a row: its version was
 * recorded without its `up()` running. A new version runs on the next deploy.
 *
 * Unlike 000032 it does not filter on `lang`: the sentences are German, and an
 * English body cannot contain them. It sets `updated_at`, so the run can be
 * checked from the public API.
 *
 * Not reverted on rollback: the old sentences are not worth restoring.
 */
final class BlogCmsFirstPersonDeRetry extends AbstractMigration
{
    public function up(): void
    {
        self::rewrite($this->getAdapter()->getConnection());
    }

    public function down(): void
    {
    }

    /** Rewrites every body holding one of the sentences; returns the rows changed. */
    public static function rewrite(PDO $conn): int
    {
        if (!class_exists(BlogCmsFirstPersonDe::class, false)) {
            require_once __DIR__ . '/20260728000032_blog_cms_first_person_de.php';
        }
        $rows = $conn->query("SELECT id, body FROM blog_post WHERE body LIKE '%Ich %'")->fetchAll(PDO::FETCH_ASSOC);
        $update = $conn->prepare('UPDATE blog_post SET body = :body, updated_at = :now WHERE id = :id');
        $changed = 0;
        foreach ($rows as $row) {
            $body = strtr((string) $row['body'], BlogCmsFirstPersonDe::PAIRS);
            if ($body !== $row['body']) {
                $update->execute([':body' => $body, ':now' => gmdate('Y-m-d H:i:s'), ':id' => $row['id']]);
                $changed++;
            }
        }
        return $changed;
    }
}
