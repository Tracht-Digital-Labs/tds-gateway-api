<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/** The public sites the backend watches for search and answer engines, and their pages. */
final class CoreCreateSeo extends AbstractMigration
{
    public function up(): void
    {
        $this->table('app_seo_site', ['id' => false, 'primary_key' => 'origin', 'collation' => 'utf8mb4_unicode_ci'])
            ->addColumn('origin', 'string', ['limit' => 191, 'null' => false])
            ->addColumn('name', 'string', ['limit' => 100, 'null' => false])
            // Public by design: the site serves it as /<key>.txt. Empty: nothing is reported.
            ->addColumn('indexnow_key', 'string', ['limit' => 128, 'default' => '', 'null' => false])
            ->addColumn('read_at', 'biginteger', ['null' => true])
            ->addColumn('issues', 'text', ['null' => true])
            ->addColumn('submitted_at', 'biginteger', ['null' => true])
            ->addColumn('submit_error', 'string', ['limit' => 300, 'null' => true])
            ->create();
        $this->table('app_seo_page', ['signed' => false, 'collation' => 'utf8mb4_unicode_ci'])
            ->addColumn('origin', 'string', ['limit' => 191, 'null' => false])
            ->addColumn('url', 'string', ['limit' => 1000, 'null' => false])
            ->addColumn('url_hash', 'char', ['limit' => 64, 'null' => false])
            ->addColumn('seen_at', 'biginteger', ['null' => false])
            ->addColumn('checked_at', 'biginteger', ['null' => true])
            // Known before the site was watched: not news for a search engine.
            ->addColumn('baseline', 'boolean', ['default' => false, 'null' => false])
            ->addColumn('content_hash', 'char', ['limit' => 64, 'null' => true])
            // Set while a change waits to be reported.
            ->addColumn('changed_at', 'biginteger', ['null' => true])
            ->addColumn('title', 'string', ['limit' => 300, 'default' => '', 'null' => false])
            ->addColumn('score_seo', 'integer', ['null' => true])
            ->addColumn('score_geo', 'integer', ['null' => true])
            ->addColumn('score_aeo', 'integer', ['null' => true])
            ->addColumn('issues', 'text', ['null' => true])
            ->addIndex(['url_hash'], ['unique' => true])
            ->addIndex(['origin', 'checked_at'])
            ->create();
        $this->table('app_seo_site')->insert(array_map(
            static fn (array $s): array => ['origin' => $s[0], 'name' => $s[1], 'indexnow_key' => $s[2]],
            [
                ['https://tracht-digital.de', 'Website', '377fed8b80ee48e65e16a062f78f5f82'],
                ['https://blog.tracht-digital.de', 'Ratgeber', 'ef85962fbaaa70d59dfe51353116de54'],
                ['https://shop.tracht-digital.de', 'Shop', '758632e058ef67ba469728d2d6e2b378'],
                ['https://tools.tracht-digital.de', 'Online-Tools', '572cd9848004fac34e00ef913df385c4'],
                ['https://freelance.tracht-digital.de', 'Freelance', 'd704366785200046d68d180d19cbef91'],
            ],
        ))->saveData();
    }

    public function down(): void
    {
        $this->table('app_seo_page')->drop()->save();
        $this->table('app_seo_site')->drop()->save();
    }
}
