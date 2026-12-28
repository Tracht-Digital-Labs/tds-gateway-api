<?php
declare(strict_types=1);

namespace Tds\Ext\SupportTickets;

use Tds\Frontend\Contract\MailPlaceholder;
use Tds\Frontend\Contract\MailTemplate;

/**
 * The default wording of the ticket notifications; an admin can change it in
 * the panel. The automatic replies to incoming mail have their own texts
 * ({@see Service\AutoReplyText}).
 */
final class TicketMailTemplates
{
    public static function newTicket(): MailTemplate
    {
        return new MailTemplate(
            'support-tickets:new',
            'Neues Support-Ticket',
            'Geht an die Verwaltung, sobald ein Ticket angelegt wird.',
            'Neues Support-Ticket {{ticket}}: {{subject}}',
            "Ein neues Support-Ticket wurde erstellt.\n\n> **Ticket:** {{ticket}}\n> **Betreff:** {{subject}}",
            self::placeholders(),
            'Neues Support-Ticket',
        );
    }

    public static function reply(): MailTemplate
    {
        return new MailTemplate(
            'support-tickets:reply',
            'Antwort auf ein Ticket',
            'Geht an den Kunden, sobald sein Ticket beantwortet wurde.',
            'Antwort zu Ihrem Ticket {{ticket}}',
            "Es gibt eine neue Antwort zu Ihrem Ticket.\n\n> **Ticket:** {{ticket}}\n> **Betreff:** {{subject}}",
            self::placeholders('subject'),
            'Neue Antwort zu Ihrem Ticket',
        );
    }

    public static function status(): MailTemplate
    {
        return new MailTemplate(
            'support-tickets:status',
            'Statusänderung eines Tickets',
            'Geht an den Kunden, sobald sich der Status seines Tickets ändert.',
            'Statusänderung zu Ihrem Ticket {{ticket}}',
            "Der Status Ihres Tickets wurde aktualisiert.\n\n> **Ticket:** {{ticket}}\n> **Betreff:** {{subject}}",
            self::placeholders('subject'),
            'Statusänderung zu Ihrem Ticket',
        );
    }

    /**
     * @param string|null $ticketRequiredIn an answer finds its ticket by the number in the subject
     * @return list<MailPlaceholder>
     */
    private static function placeholders(?string $ticketRequiredIn = null): array
    {
        return [
            new MailPlaceholder('ticket', 'Ticketnummer mit #', '#42', $ticketRequiredIn),
            new MailPlaceholder('subject', 'Betreff des Tickets', 'Anmeldung klappt nicht'),
        ];
    }
}
