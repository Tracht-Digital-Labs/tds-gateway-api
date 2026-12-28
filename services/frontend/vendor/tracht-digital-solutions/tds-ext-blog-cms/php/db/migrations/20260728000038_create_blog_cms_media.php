<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Images uploaded for articles: covers and pictures in the text. An article
 * points at one by its public address, which carries the random `media_key`.
 *
 * The bytes live in the database, like the website CMS's `cms_media`: the
 * production host has no directory that survives a deploy. A new upload gets a
 * new key, so a served image never changes and can be cached for good.
 */
final class CreateBlogCmsMedia extends AbstractMigration
{
    public function change(): void
    {
        $this->table('blog_media', [
            'signed' => false,
            'engine' => 'InnoDB',
            'collation' => 'utf8mb4_unicode_ci',
        ])
            ->addColumn('blog_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('media_key', 'string', ['limit' => 32, 'null' => false])
            ->addColumn('filename', 'string', ['limit' => 255, 'null' => false])
            ->addColumn('alt', 'string', ['limit' => 300, 'null' => false, 'default' => ''])
            ->addColumn('mime_type', 'string', ['limit' => 64, 'null' => false])
            ->addColumn('width', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('height', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('size_bytes', 'integer', ['signed' => false, 'null' => false])
            // 16777215 bytes: MEDIUMBLOB.
            ->addColumn('content', 'blob', ['limit' => 16777215, 'null' => false])
            ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP'])
            ->addIndex(['media_key'], ['unique' => true, 'name' => 'uniq_blog_media_key'])
            ->addForeignKey('blog_id', 'blog', 'id', ['delete' => 'CASCADE'])
            ->create();
    }
}
