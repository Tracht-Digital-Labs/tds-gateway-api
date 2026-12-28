<?php
declare(strict_types=1);

namespace Tds\Ext\Shop\Domain;

use PDO;

/** Named affiliate links behind the shop's `/go/<slug>` redirect. */
final class ShortLinkRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * What is wrong with a link, in German, or null.
     *
     * Amazon targets are refused: the partner programme forbids shortening a
     * link so that readers cannot tell it leads to Amazon. An Amazon product
     * belongs in the catalogue, whose card names the merchant.
     */
    public static function problem(string $slug, string $label, string $url): ?string
    {
        if (preg_match('/^(?=.*[a-z])[a-z0-9]+(-[a-z0-9]+)*$/', $slug) !== 1 || strlen($slug) < 2 || strlen($slug) > 64) {
            return 'Das Kürzel braucht 2 bis 64 Zeichen: Kleinbuchstaben, Ziffern und Bindestriche, nicht nur Ziffern.';
        }
        if ($label === '' || mb_strlen($label) > 200) {
            return 'Die Bezeichnung fehlt oder ist länger als 200 Zeichen.';
        }
        $parts = parse_url($url);
        $host = strtolower((string) ($parts['host'] ?? ''));
        if (
            strlen($url) > 2000
            || preg_match('/[\s\x00-\x1f]/', $url) === 1
            || !in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true)
            || !str_contains($host, '.')
            || isset($parts['user'])
        ) {
            return 'Das Ziel muss eine vollständige Adresse sein, die mit https:// beginnt.';
        }
        if (preg_match('/(^|\.)(amazon\.[a-z.]+|amzn\.(to|eu|com|asia)|a\.co)$/', $host) === 1) {
            return 'Amazon-Links gehören als Produkt in den Shop. Das Partnerprogramm verlangt, dass Leser das Ziel Amazon erkennen.';
        }
        return null;
    }

    /** @return list<array<string,mixed>> each with its clicks of the last 30 days */
    public function all(): array
    {
        return $this->pdo->query(
            'SELECT l.id, l.slug, l.label, l.target_url, l.active, COALESCE(SUM(c.clicks), 0) AS clicks
             FROM shop_short_link l
             LEFT JOIN shop_short_link_click c ON c.link_id = l.id AND c.day > (CURDATE() - INTERVAL 30 DAY)
             GROUP BY l.id, l.slug, l.label, l.target_url, l.active
             ORDER BY l.label, l.id'
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    public function slugExists(string $slug): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM shop_short_link WHERE slug = :s');
        $stmt->execute(['s' => $slug]);
        return $stmt->fetchColumn() !== false;
    }

    /** @return array<string,mixed>|null */
    public function find(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT id, slug, label, target_url, active FROM shop_short_link WHERE id = :id');
        $stmt->execute(['id' => $id]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function create(string $slug, string $label, string $url): void
    {
        $this->pdo->prepare('INSERT INTO shop_short_link (slug, label, target_url) VALUES (:s, :l, :u)')
            ->execute(['s' => $slug, 'l' => $label, 'u' => $url]);
    }

    public function update(int $id, string $label, string $url, bool $active): void
    {
        $this->pdo->prepare('UPDATE shop_short_link SET label = :l, target_url = :u, active = :a WHERE id = :id')
            ->execute(['l' => $label, 'u' => $url, 'a' => $active ? 1 : 0, 'id' => $id]);
    }

    public function delete(int $id): void
    {
        $this->pdo->prepare('DELETE FROM shop_short_link WHERE id = :id')->execute(['id' => $id]);
    }

    /** The active link's target, with the click counted; null when there is none. */
    public function follow(string $slug): ?string
    {
        $stmt = $this->pdo->prepare('SELECT id, target_url FROM shop_short_link WHERE slug = :s AND active = 1');
        $stmt->execute(['s' => $slug]);
        $link = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($link === false) {
            return null;
        }
        try {
            $this->pdo->prepare(
                'INSERT INTO shop_short_link_click (link_id, day, clicks) VALUES (:id, CURDATE(), 1)
                 ON DUPLICATE KEY UPDATE clicks = clicks + 1'
            )->execute(['id' => $link['id']]);
        } catch (\PDOException) {
            // A lost count is never worth failing the reader's click over.
        }
        return (string) $link['target_url'];
    }
}
