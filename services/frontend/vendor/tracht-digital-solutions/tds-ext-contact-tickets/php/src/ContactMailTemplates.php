<?php
declare(strict_types=1);

namespace Tds\Ext\ContactTickets;

use Tds\Frontend\Contract\MailPlaceholder;
use Tds\Frontend\Contract\MailTemplate;

/** The default wording of this module's mails; an admin can change it in the panel. */
final class ContactMailTemplates
{
    /** To the admin, for every request the form stores. */
    public static function newRequest(): MailTemplate
    {
        return new MailTemplate(
            'contact-tickets:new',
            'Neue Kontaktanfrage',
            'Geht an die Verwaltung, sobald jemand das Kontaktformular abschickt.',
            'Neue Kontaktanfrage #{{number}} von {{name}}',
            "Über das Kontaktformular ist eine Anfrage eingegangen.\n\n"
                . "> **Name:** {{name}}\n> **E-Mail:** {{email}}\n> **Firma:** {{company}}\n> **Betreff:** {{subject}}\n\n"
                . "{{message}}\n\n"
                . 'Eine Antwort auf diese E-Mail geht direkt an {{name}}.',
            [
                new MailPlaceholder('number', 'Nummer der Anfrage', '128'),
                new MailPlaceholder('name', 'Name des Absenders', 'Erika Muster'),
                new MailPlaceholder('email', 'E-Mail-Adresse des Absenders', 'erika@example.de'),
                new MailPlaceholder('company', 'Firma, falls angegeben', 'Muster GmbH'),
                new MailPlaceholder('subject', 'Betreff, falls angegeben', 'Neue Website'),
                new MailPlaceholder('message', 'Nachricht', "Guten Tag,\n\nwir suchen Unterstützung für unsere neue Website. Wann passt ein kurzes Telefonat?"),
            ],
            'Neue Kontaktanfrage',
        );
    }

    /**
     * To the sender, once a request is stored.
     *
     * No placeholders on purpose: the address is unverified, so anything the
     * form could put in here would be a way to mail strangers a text of one's
     * own. The request's number is left out too, because the support ingest
     * would take a `#12` in the subject of an answer for a ticket.
     */
    public static function confirmation(string $lang): MailTemplate
    {
        return $lang === 'en'
            ? new MailTemplate(
                'contact-tickets:confirmation-en',
                'Eingangsbestätigung für eine Kontaktanfrage (Englisch)',
                'Geht an den Absender, wenn die Anfrage von einer englischen Seite kommt.',
                'We have received your message',
                "Hello,\n\nYour message has arrived, and we will reply by email.\n\n"
                    . 'If you did not contact us, someone probably entered your address by mistake. In that case you can ignore this email.',
                [],
                'Thank you for your message',
                lang: 'en',
            )
            : new MailTemplate(
                'contact-tickets:confirmation',
                'Eingangsbestätigung für eine Kontaktanfrage',
                'Geht an den Absender, sobald die Anfrage gespeichert ist. Höchstens eine je Adresse in 24 Stunden.',
                'Ihre Nachricht ist bei uns eingegangen',
                "Guten Tag,\n\nvielen Dank für Ihre Nachricht. Sie ist bei uns angekommen, wir antworten Ihnen per E-Mail.\n\n"
                    . 'Sie haben uns nicht geschrieben? Dann wurde Ihre Adresse versehentlich eingetragen und Sie können diese E-Mail ignorieren.',
                [],
                'Vielen Dank für Ihre Nachricht',
            );
    }

    /** To the sender, written by hand in the inbox. */
    public static function reply(): MailTemplate
    {
        return new MailTemplate(
            'contact-tickets:reply',
            'Antwort auf eine Kontaktanfrage',
            'Rahmen um die Antwort, die im Posteingang geschrieben und an den Absender geschickt wird.',
            'Re: {{subject}}',
            '{{message}}',
            [
                new MailPlaceholder('message', 'Die geschriebene Antwort', "Guten Tag Frau Muster,\n\nvielen Dank für Ihre Anfrage. Passt Ihnen Dienstag um 10 Uhr?\n\nMit freundlichen Grüßen\nTracht Digital Solutions", 'body'),
                new MailPlaceholder('subject', 'Betreff der Anfrage', 'Neue Website'),
                new MailPlaceholder('name', 'Name des Absenders', 'Erika Muster'),
            ],
        );
    }
}
