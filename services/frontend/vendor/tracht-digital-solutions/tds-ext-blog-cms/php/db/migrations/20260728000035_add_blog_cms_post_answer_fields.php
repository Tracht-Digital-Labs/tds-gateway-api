<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Answer blocks per article and language: a short answer to the title's
 * question, the slug of the shop service that fits it, and a short FAQ
 * (JSON list of {question, answer}, at most six). All optional.
 */
final class AddBlogCmsPostAnswerFields extends AbstractMigration
{
    public function change(): void
    {
        $this->table('blog_post')
            ->addColumn('short_answer', 'string', ['limit' => 400, 'null' => true, 'after' => 'meta_description'])
            ->addColumn('related_product', 'string', ['limit' => 100, 'null' => true, 'after' => 'short_answer'])
            ->addColumn('faq', 'text', ['null' => true, 'after' => 'related_product'])
            ->update();
    }
}
