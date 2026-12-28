<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * The board's columns as statuses of a contact request, and the order an admin
 * dragged the cards into. A NULL position means "never moved by hand".
 */
final class AddContactTicketsBoard extends AbstractMigration
{
    public function up(): void
    {
        $this->table('contact_message')
            ->changeColumn('status', 'enum', [
                'values' => ['new', 'handled', 'spam', 'backlog', 'in_progress', 'waiting'],
                'default' => 'new',
            ])
            ->addColumn('board_position', 'double', ['null' => true, 'after' => 'status'])
            ->update();
    }

    public function down(): void
    {
        $this->execute("UPDATE contact_message SET status = 'new' WHERE status IN ('backlog', 'in_progress', 'waiting')");
        $this->table('contact_message')
            ->changeColumn('status', 'enum', ['values' => ['new', 'handled', 'spam'], 'default' => 'new'])
            ->removeColumn('board_position')
            ->update();
    }
}
