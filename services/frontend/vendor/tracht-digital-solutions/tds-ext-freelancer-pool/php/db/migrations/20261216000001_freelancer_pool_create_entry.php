<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * The freelancer pool: one row per sign-up from the public form.
 *
 * Band `20261216*` belongs to this module. The class name starts with the
 * module id, because every extension's migrations load into one PHP process.
 * `ip_hash` is a salted hash for the rate limit, never the address.
 */
final class FreelancerPoolCreateEntry extends AbstractMigration
{
    public function change(): void
    {
        $this->table('freelancer_pool_entry', ['signed' => false])
            ->addColumn('name', 'string', ['limit' => 200])
            ->addColumn('email', 'string', ['limit' => 254])
            ->addColumn('phone', 'string', ['limit' => 50, 'null' => true])
            ->addColumn('location', 'string', ['limit' => 200, 'null' => true])
            ->addColumn('work_mode', 'string', ['limit' => 20, 'null' => true])
            ->addColumn('skills', 'string', ['limit' => 1000])
            ->addColumn('message', 'text', ['null' => true])
            ->addColumn('links', 'text')
            ->addColumn('lang', 'string', ['limit' => 2, 'default' => 'de'])
            ->addColumn('status', 'string', ['limit' => 20, 'default' => 'new'])
            ->addColumn('note', 'text', ['null' => true])
            ->addColumn('consent_at', 'datetime')
            ->addColumn('consent_version', 'string', ['limit' => 20])
            ->addColumn('ip_hash', 'string', ['limit' => 64, 'null' => true])
            ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP'])
            ->addColumn('updated_at', 'datetime', ['null' => true])
            ->addIndex(['status'])
            ->addIndex(['created_at'])
            ->addIndex(['ip_hash'])
            ->create();
    }
}
