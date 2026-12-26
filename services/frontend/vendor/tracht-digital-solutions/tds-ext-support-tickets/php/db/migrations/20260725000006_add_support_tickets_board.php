<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * What the admin panel's board needs from a ticket:
 *
 *  - `ticket_status.stage` puts every status into one of the board's fixed
 *    columns. Status names are editable, so a column must never depend on one.
 *  - `ticket.board_position` keeps the order an admin dragged the cards into.
 *    NULL means "never moved by hand"; the board then sorts by age.
 *  - a "Backlog" status, hidden from customers (they read "In Bearbeitung").
 */
final class AddSupportTicketsBoard extends AbstractMigration
{
    public function up(): void
    {
        $this->table('ticket_status')
            ->addColumn('stage', 'enum', [
                'values' => ['backlog', 'open', 'in_progress', 'waiting', 'done'],
                'default' => 'in_progress',
                'after' => 'color',
            ])
            ->update();
        $this->table('ticket')
            ->addColumn('board_position', 'double', ['null' => true, 'after' => 'priority'])
            ->update();

        $this->execute("UPDATE ticket_status SET stage = 'waiting' WHERE name LIKE 'Warten%'");
        $this->execute("UPDATE ticket_status SET stage = 'open' WHERE is_default = 1");
        $this->execute("UPDATE ticket_status SET stage = 'done' WHERE is_terminal = 1");

        // An admin may already have made a backlog status of their own.
        $this->execute("UPDATE ticket_status SET stage = 'backlog' WHERE name = 'Backlog' AND is_terminal = 0");
        $this->execute(
            "INSERT INTO ticket_status (name, color, stage, sort_order, visible_to_customer, is_terminal, is_default)
             SELECT 'Backlog', 'neutral', 'backlog', COALESCE(MIN(sort_order), 10) - 5, 0, 0, 0
             FROM ticket_status HAVING COALESCE(SUM(stage = 'backlog'), 0) = 0"
        );
    }

    /** The backlog status stays: tickets may be using it. */
    public function down(): void
    {
        $this->table('ticket')->removeColumn('board_position')->update();
        $this->table('ticket_status')->removeColumn('stage')->update();
    }
}
