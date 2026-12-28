<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Affiliate links that belong to no product: `/go/<slug>` on the shop's domain.
 *
 * Clicks are a daily total per link, like `shop_click`: no IP, no cookie, no
 * time of day.
 */
final class ShopCreateShortLink extends AbstractMigration
{
    public function change(): void
    {
        $options = ['signed' => false, 'engine' => 'InnoDB', 'collation' => 'utf8mb4_unicode_ci'];

        $this->table('shop_short_link', $options)
            ->addColumn('slug', 'string', ['limit' => 64, 'null' => false])
            ->addColumn('label', 'string', ['limit' => 200, 'null' => false])
            ->addColumn('target_url', 'string', ['limit' => 2000, 'null' => false])
            ->addColumn('active', 'boolean', ['null' => false, 'default' => true])
            ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP'])
            ->addIndex(['slug'], ['unique' => true, 'name' => 'uniq_shop_short_link_slug'])
            ->create();

        $this->table('shop_short_link_click', ['id' => false, 'primary_key' => ['link_id', 'day']] + $options)
            ->addColumn('link_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('day', 'date', ['null' => false])
            ->addColumn('clicks', 'integer', ['signed' => false, 'null' => false, 'default' => 0])
            ->addForeignKey('link_id', 'shop_short_link', 'id', ['delete' => 'CASCADE'])
            ->create();
    }
}
