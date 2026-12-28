<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Who may open a ticket by email: a person (one address) or a company (its
 * address in the company directory plus, optionally, a mail domain).
 *
 * `company_id` has no foreign key, like `ticket.customer_id`: the company table
 * belongs to another module that is not part of every product.
 */
final class CreateSupportTicketsEmailSender extends AbstractMigration
{
    public function change(): void
    {
        $this->table('ticket_email_sender', [
            'signed' => false,
            'engine' => 'InnoDB',
            'collation' => 'utf8mb4_unicode_ci',
        ])
            ->addColumn('kind', 'enum', ['values' => ['person', 'company'], 'null' => false])
            // A person's address, or a company's domain. Empty for a company
            // that is recognised by its directory address alone.
            ->addColumn('address', 'string', ['limit' => 190, 'null' => false, 'default' => ''])
            ->addColumn('name', 'string', ['limit' => 200, 'null' => true])
            ->addColumn('company_id', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP'])
            ->addIndex(['kind', 'address'], ['name' => 'idx_ticket_email_sender_address'])
            ->create();
    }
}
