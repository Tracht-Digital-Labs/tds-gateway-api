<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/** Whether an image was made with AI; the blog then says so on the picture. */
final class AddBlogCmsMediaAi extends AbstractMigration
{
    public function change(): void
    {
        $this->table('blog_media')
            ->addColumn('ai_generated', 'boolean', ['null' => false, 'default' => false, 'after' => 'alt'])
            ->update();
    }
}
