<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * `tools_config.slug`: the last part of a tool's public address, which is not
 * its id for most tools. The site reports it with the catalog; empty until then.
 */
final class ToolsAddPageSlug extends AbstractMigration
{
    public function change(): void
    {
        $this->table('tools_config')
            ->addColumn('slug', 'string', ['limit' => 160, 'null' => true, 'after' => 'tool_id'])
            ->update();
    }
}
