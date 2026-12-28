<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * One row per automatic reply. It limits how often an address is answered,
 * which is what ends a loop with another machine: the platform's mailer cannot
 * mark its mails as automatic.
 */
final class CreateSupportTicketsAutoreply extends AbstractMigration
{
    public function change(): void
    {
        $this->table('ticket_autoreply', [
            'signed' => false,
            'engine' => 'InnoDB',
            'collation' => 'utf8mb4_unicode_ci',
        ])
            ->addColumn('recipient', 'string', ['limit' => 190, 'null' => false])
            ->addColumn('kind', 'enum', ['values' => ['new', 'reply', 'rejected'], 'null' => false])
            ->addColumn('ticket_id', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('sent_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP'])
            ->addIndex(['recipient', 'sent_at'], ['name' => 'idx_ticket_autoreply_recipient'])
            ->create();
    }
}
