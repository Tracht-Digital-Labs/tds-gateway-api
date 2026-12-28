<?php
declare(strict_types=1);

use Phinx\Db\Adapter\MysqlAdapter;
use Phinx\Migration\AbstractMigration;

/**
 * Digital business cards built with the premium card tool, one per user,
 * served publicly at tools.tracht-digital.de/karte/<slug>.
 *
 * Class name prefixed with the module id and the version globally unique — all
 * extensions share one phinxlog. MySQL-8-safe: unsigned id, NOT NULL keys.
 * `app_user_id` references tds-auth-api's app_user without a cross-domain FK,
 * like `tools_studio_project`. Both unique indexes carry a rule the API relies
 * on: one card per account, and a slug is never shared (a taken slug is a 409,
 * never an overwrite). `owner_is_admin` is written on every save so the public
 * read can keep an admin's card online without a subscription of its own.
 */
final class ToolsCreateCardPage extends AbstractMigration
{
    public function change(): void
    {
        $this->table('tools_card_page', ['signed' => false])
            ->addColumn('app_user_id', 'integer', ['signed' => false])
            ->addColumn('slug', 'string', ['limit' => 40])
            ->addColumn('published', 'boolean', ['default' => false])
            ->addColumn('owner_is_admin', 'boolean', ['default' => false])
            ->addColumn('data', 'text', ['limit' => MysqlAdapter::TEXT_REGULAR])
            ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP'])
            ->addColumn('updated_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP'])
            ->addIndex(['app_user_id'], ['unique' => true])
            ->addIndex(['slug'], ['unique' => true])
            ->create();
    }
}
