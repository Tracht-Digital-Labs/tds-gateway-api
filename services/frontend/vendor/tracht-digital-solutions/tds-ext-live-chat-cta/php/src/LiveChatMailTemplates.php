<?php
declare(strict_types=1);

namespace Tds\Ext\LiveChatCta;

use Tds\Frontend\Contract\MailPlaceholder;
use Tds\Frontend\Contract\MailTemplate;

/** The default wording of the widget's mails to the support agent; an admin can change it in the panel. */
final class LiveChatMailTemplates
{
    public static function message(): MailTemplate
    {
        return new MailTemplate(
            'live-chat-cta:message',
            'Neue Live-Chat-Nachricht',
            'Geht an die Support-Adresse, sobald ein Besucher im Live-Chat schreibt.',
            'Neue Live-Chat-Nachricht (Session #{{session}})',
            "> {{message}}\n\nDie Antwort schreiben Sie im Panel unter „Live-Chat“.",
            [
                new MailPlaceholder('session', 'Nummer des Chats', '31'),
                new MailPlaceholder('message', 'Nachricht, gekürzt auf 500 Zeichen', 'Hallo, bieten Sie auch Wartung für bestehende Websites an?'),
            ],
            'Neue Nachricht im Live-Chat',
        );
    }

    public static function contact(): MailTemplate
    {
        return new MailTemplate(
            'live-chat-cta:contact',
            'Kontaktanfrage aus dem Live-Chat-Fenster',
            'Geht an die Support-Adresse, sobald jemand das Kontaktformular im Chat-Fenster abschickt.',
            'Neue Kontaktanfrage #{{number}} von {{name}}',
            "Über das Kontaktformular im Chat-Fenster ist eine Anfrage eingegangen.\n\n"
                . "> **Name:** {{name}}\n> **E-Mail:** {{email}}\n> **Betreff:** {{subject}}\n\n"
                . "{{message}}\n\n"
                . 'Eine Antwort auf diese E-Mail geht direkt an {{name}}.',
            [
                new MailPlaceholder('number', 'Nummer der Anfrage', '12'),
                new MailPlaceholder('name', 'Name des Absenders', 'Erika Muster'),
                new MailPlaceholder('email', 'E-Mail-Adresse des Absenders', 'erika@example.de'),
                new MailPlaceholder('subject', 'Betreff, falls angegeben', 'Wartungsvertrag'),
                new MailPlaceholder('message', 'Nachricht', 'Guten Tag, was kostet die Wartung einer kleinen Website im Monat?'),
            ],
            'Neue Kontaktanfrage',
        );
    }
}
