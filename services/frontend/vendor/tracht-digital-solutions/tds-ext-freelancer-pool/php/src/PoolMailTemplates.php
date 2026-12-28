<?php
declare(strict_types=1);

namespace Tds\Ext\FreelancerPool;

use Tds\Frontend\Contract\MailPlaceholder;
use Tds\Frontend\Contract\MailTemplate;

/** The default wording of this module's mail; an admin can change it in the panel. */
final class PoolMailTemplates
{
    /** To the admin, for every sign-up. */
    public static function newEntry(): MailTemplate
    {
        return new MailTemplate(
            'freelancer-pool:new',
            'Neuer Eintrag im Freelancer-Pool',
            'Geht an die Verwaltung, sobald sich jemand in den Freelancer-Pool einträgt.',
            'Neuer Eintrag im Freelancer-Pool #{{number}}: {{name}}',
            "> **Name:** {{name}}\n> **E-Mail:** {{email}}\n> **Links:** {{links}}\n\n{{skills}}\n\n"
                . 'Eine Antwort auf diese E-Mail geht direkt an {{name}}.',
            [
                new MailPlaceholder('number', 'Nummer des Eintrags', '17'),
                new MailPlaceholder('name', 'Name', 'Erika Muster'),
                new MailPlaceholder('email', 'E-Mail-Adresse', 'erika@example.de'),
                new MailPlaceholder('skills', 'Beschreibung der Fähigkeiten', 'Barrierefreie Oberflächen mit React und TypeScript, zehn Jahre Erfahrung.'),
                new MailPlaceholder('links', 'Links, falls angegeben', 'https://example.de/portfolio'),
            ],
            'Neuer Eintrag im Freelancer-Pool',
        );
    }
}
