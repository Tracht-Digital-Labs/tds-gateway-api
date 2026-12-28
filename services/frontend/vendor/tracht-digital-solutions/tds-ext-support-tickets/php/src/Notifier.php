<?php
declare(strict_types=1);

namespace Tds\Ext\SupportTickets;

use Tds\Ext\SupportTickets\Domain\TicketSettings;
use Tds\Frontend\Contract\Email;
use Tds\Frontend\Contract\Mailer;
use Tds\Frontend\Contract\MailTemplate;

/**
 * Ticket notifications through the CORE {@see Mailer}, each gated by an admin
 * toggle in {@see TicketSettings} (and no-op when the core mailer is
 * unconfigured or a recipient is missing). Three events, matching the toggle
 * registry:
 *   - new ticket      → admin      (notify_admin_on_new)
 *   - owner reply     → customer   (notify_customer_on_reply)
 *   - status change   → customer   (notify_customer_on_status)
 *
 * The admin recipient is `TICKET_ADMIN_EMAIL`; the customer recipient is the
 * ticket's `from_email` (set for contact/email tickets). Portal customers
 * without a stored email get no mail until the customer-directory port lands.
 */
final class Notifier
{
    public function __construct(
        private readonly Mailer $mailer,
        private readonly TicketSettings $settings,
        private readonly string $adminEmail,
    ) {
    }

    public function onNewTicket(int $id, string $subject): void
    {
        if (!$this->settings->enabled('notify_admin_on_new') || $this->adminEmail === '') {
            return;
        }
        $this->send(TicketMailTemplates::newTicket(), $this->adminEmail, $id, $subject);
    }

    public function onOwnerReply(int $id, string $subject, ?string $customerEmail): void
    {
        if (!$this->settings->enabled('notify_customer_on_reply')) {
            return;
        }
        $this->send(TicketMailTemplates::reply(), $customerEmail, $id, $subject);
    }

    public function onStatusChange(int $id, string $subject, ?string $customerEmail): void
    {
        if (!$this->settings->enabled('notify_customer_on_status')) {
            return;
        }
        $this->send(TicketMailTemplates::status(), $customerEmail, $id, $subject);
    }

    private function send(MailTemplate $template, ?string $to, int $id, string $subject): void
    {
        if ($to === null || $to === '' || !$this->mailer->isConfigured()) {
            return;
        }
        $this->mailer->send(Email::fromTemplate($template, $to, '', ['ticket' => "#{$id}", 'subject' => $subject]));
    }
}
