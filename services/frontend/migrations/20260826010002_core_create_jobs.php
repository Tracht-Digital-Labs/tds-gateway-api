<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Work the backend does by itself: each job's schedule, state and last result.
 * Times are Unix seconds, so no session time zone or clock change shifts them.
 */
final class CoreCreateJobs extends AbstractMigration
{
    public function change(): void
    {
        $this->table('app_job', ['signed' => false, 'collation' => 'utf8mb4_unicode_ci'])
            // A module's job by its id; NULL for one created in the panel.
            ->addColumn('job_key', 'string', ['limit' => 120, 'null' => true])
            // Panel jobs only.
            ->addColumn('title', 'string', ['limit' => 150, 'default' => '', 'null' => false])
            ->addColumn('url', 'string', ['limit' => 1000, 'null' => true])
            // Cron expression; NULL is the module's default, '' runs once at next_run.
            ->addColumn('schedule', 'string', ['limit' => 120, 'null' => true])
            ->addColumn('enabled', 'boolean', ['default' => true, 'null' => false])
            ->addColumn('next_run', 'biginteger', ['null' => true])
            // While a run holds the job; a crashed run frees it when this passes.
            ->addColumn('lease_until', 'biginteger', ['null' => true])
            ->addColumn('last_started', 'biginteger', ['null' => true])
            ->addColumn('last_finished', 'biginteger', ['null' => true])
            ->addColumn('last_ok', 'boolean', ['null' => true])
            ->addColumn('last_message', 'string', ['limit' => 500, 'null' => true])
            ->addIndex(['job_key'], ['unique' => true])
            ->addIndex(['enabled', 'next_run'])
            ->create();

        $this->table('app_job_tick', ['id' => false, 'primary_key' => 'source', 'collation' => 'utf8mb4_unicode_ci'])
            ->addColumn('source', 'string', ['limit' => 20, 'null' => false])
            ->addColumn('at', 'biginteger', ['null' => false])
            ->create();
    }
}
