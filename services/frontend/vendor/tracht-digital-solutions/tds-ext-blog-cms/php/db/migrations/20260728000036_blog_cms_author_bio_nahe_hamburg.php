<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * The author bio says "in der Nähe von Hamburg" (the wording the live bio was
 * edited to by hand), never "Schwarzenbek bei Hamburg"
 * (2026-12-21, house copy rule). The seeding migrations 000007 and 000010
 * wrote the old sentence into `blog_author`; they have run and stay as they
 * are, so this rewrites the live row. Only the old opening sentence is
 * replaced, so a bio edited by hand since keeps its own words.
 *
 * Not reverted on rollback: the old sentence is not worth restoring.
 */
final class BlogCmsAuthorBioNaheHamburg extends AbstractMigration
{
    private const OLD = 'Freier Entwickler aus Schwarzenbek bei Hamburg.';
    private const NEW = 'Freier Entwickler mit Sitz in der Nähe von Hamburg.';

    public function up(): void
    {
        $conn = $this->getAdapter()->getConnection();
        $rows = $conn->query("SELECT id, bio FROM blog_author WHERE bio LIKE '%Schwarzenbek bei Hamburg%'")
            ->fetchAll(PDO::FETCH_ASSOC);
        $update = $conn->prepare('UPDATE blog_author SET bio = :bio WHERE id = :id');
        foreach ($rows as $row) {
            $bio = str_replace(self::OLD, self::NEW, (string) $row['bio']);
            if ($bio !== $row['bio']) {
                $update->execute([':bio' => $bio, ':id' => $row['id']]);
            }
        }
    }

    public function down(): void
    {
    }
}
