<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * No German article sentence opens with "Ich" (2026-12-08). Replaces the
 * sentences the seeds and rewrites wrote, whole sentences only, so an article
 * edited in the panel keeps its wording. Runs after every seed and rewrite.
 *
 * Not reverted on rollback: the old sentences are not worth restoring.
 */
final class BlogCmsFirstPersonDe extends AbstractMigration
{
    /** Seeded sentence => rewrite. */
    public const PAIRS = [
        'Ich sage Ihnen, wo der Engpass liegt.'
            => 'Wo der Engpass liegt, sage ich Ihnen.',
        'Ich stelle Ihnen eine passende Ausstattungsliste zusammen.'
            => 'Eine passende Ausstattungsliste stelle ich Ihnen zusammen.',
        'Ich prüfe sie mit Ihnen und richte bei Bedarf eine 3-2-1-Lösung ein.'
            => 'Gemeinsam prüfen wir sie, und bei Bedarf richte ich eine 3-2-1-Lösung ein.',
        'Ich richte Sicherheitsschlüssel für Ihr Team ein und sichere die wichtigsten Konten gemeinsam mit Ihnen ab.'
            => 'Sicherheitsschlüssel für Ihr Team richte ich ein und sichere die wichtigsten Konten gemeinsam mit Ihnen ab.',
        'Ich stelle Ihnen die passende Technik zusammen.'
            => 'Die passende Technik stelle ich Ihnen zusammen.',
        'Ich helfe bei Struktur, Scanner-Einrichtung und der Anbindung an Ihre Buchhaltung.'
            => 'Bei Struktur, Scanner-Einrichtung und der Anbindung an Ihre Buchhaltung helfe ich Ihnen.',
        'Ich richte VPN, Reiserouter und Geräte so ein, dass sie unterwegs einfach funktionieren.'
            => 'VPN, Reiserouter und Geräte richte ich so ein, dass sie unterwegs einfach funktionieren.',
        'Ich prüfe, welche Geräte in Ihrem Büro geschützt werden sollten, und richte USV und automatisches Herunterfahren für Sie ein.'
            => 'Gern prüfe ich, welche Geräte in Ihrem Büro geschützt werden sollten, und richte USV und automatisches Herunterfahren für Sie ein.',
        'Ich sage Ihnen ehrlich, ob sich eine Umsetzung lohnt, und wenn nicht, auch das.'
            => 'Sie bekommen eine ehrliche Einschätzung, ob sich eine Umsetzung lohnt, und wenn nicht, auch das.',
        'Ich habe Kunden schon davon abgeraten, eine gut funktionierende Tabelle zu ersetzen.'
            => 'Es kam schon vor, dass ich Kunden davon abgeraten habe, eine gut funktionierende Tabelle zu ersetzen.',
        'Ich sage Ihnen ehrlich, ob sich ein Wechsel rechnet, und wenn nicht, auch das.'
            => 'Sie bekommen eine ehrliche Einschätzung, ob sich ein Wechsel rechnet, und wenn nicht, auch das.',
        'Ich sage Ihnen, welcher der drei Wege zu Ihnen passt: Shop, Abholung oder Katalog.'
            => 'Welcher der drei Wege zu Ihnen passt, sage ich Ihnen: Shop, Abholung oder Katalog.',
    ];

    public function up(): void
    {
        $conn = $this->getAdapter()->getConnection();
        $rows = $conn->query("SELECT id, body FROM blog_post WHERE lang = 'de'")->fetchAll(PDO::FETCH_ASSOC);
        $update = $conn->prepare('UPDATE blog_post SET body = :body WHERE id = :id');
        foreach ($rows as $row) {
            $body = strtr((string) $row['body'], self::PAIRS);
            if ($body !== $row['body']) {
                $update->execute([':body' => $body, ':id' => $row['id']]);
            }
        }
    }

    public function down(): void
    {
    }
}
