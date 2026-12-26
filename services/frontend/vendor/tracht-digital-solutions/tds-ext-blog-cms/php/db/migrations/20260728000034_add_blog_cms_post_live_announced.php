<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * When the public site was last told that a post went live.
 *
 * A post with a `published_at` in the future is scheduled: the public reads
 * hide it until then. Nothing happens at that moment by itself, so the page
 * cache would keep serving the listings without it. `POST /blog-cms/scheduled`
 * (called every 15 minutes) looks for published rows that are due and have no
 * value here, asks the site to rebuild their pages, and stamps this column.
 *
 * A save of an already-due post stamps it too, because the save itself fires
 * the cache event. Every row that is public today is stamped with its own
 * publication date, so the first scheduled run does not re-announce the
 * whole archive.
 */
final class AddBlogCmsPostLiveAnnounced extends AbstractMigration
{
    public function up(): void
    {
        $this->table('blog_post')
            ->addColumn('live_announced_at', 'datetime', [
                'null' => true,
                'comment' => 'When the page cache was asked to show this post; null = due announcement pending.',
            ])
            ->update();

        $this->execute(
            'UPDATE blog_post SET live_announced_at = published_at
             WHERE draft = 0 AND published_at IS NOT NULL'
        );
    }

    public function down(): void
    {
        $this->table('blog_post')->removeColumn('live_announced_at')->update();
    }
}
