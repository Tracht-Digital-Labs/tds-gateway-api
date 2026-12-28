<?php
declare(strict_types=1);

namespace Tds\CoreFrontendApi\Seo;

use PDO;
use Tds\CoreFrontendApi\Jobs\UrlFetch;

/**
 * Watches the public sites for search, AI and answer engines, by itself:
 *
 * 1. once an hour it reads each site's sitemap, robots.txt and llms.txt,
 * 2. it checks new pages at once and every other page once a day ({@see PageAudit}),
 * 3. it reports new and changed pages to the search engines (IndexNow: Bing,
 *    Yandex, Seznam, Naver; Bing's index also feeds Copilot and ChatGPT search).
 *
 * It works on the live pages, so it needs nothing from the modules that write them.
 */
final class SeoMonitor
{
    private const SITEMAP_EVERY = 3600;
    private const CHECK_EVERY = 86400;
    private const PAGES_PER_RUN = 40;
    private const SECONDS_PER_RUN = 45;
    private const MAX_PAGES = 3000;
    private const INDEXNOW = 'https://api.indexnow.org/indexnow';
    /** Who answers questions with web pages; shut out, a site is missing there. */
    private const AI_AGENTS = ['GPTBot', 'OAI-SearchBot', 'ChatGPT-User', 'ClaudeBot', 'Claude-SearchBot', 'PerplexityBot', 'Google-Extended'];

    /** @param \Closure(string, ?string): array{status:int,body:string,type:string} $http address, posted JSON */
    public function __construct(private readonly PDO $pdo, private readonly \Closure $http)
    {
    }

    public static function overHttps(PDO $pdo): self
    {
        return new self($pdo, static fn (string $url, ?string $json): array => UrlFetch::get($url, 15, 5_000_000, $json));
    }

    /** One bounded run; returns what it did, for the panel. */
    public function run(?int $now = null): string
    {
        $now ??= time();
        $started = microtime(true);
        $stmt = $this->pdo->prepare('SELECT * FROM app_seo_site WHERE read_at IS NULL OR read_at <= :old ORDER BY read_at');
        $stmt->execute([':old' => $now - self::SITEMAP_EVERY]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $site) {
            $this->readSite($site, $now);
        }

        $stmt = $this->pdo->prepare(
            'SELECT id, url FROM app_seo_page WHERE checked_at IS NULL OR checked_at <= :old
             ORDER BY checked_at, id LIMIT ' . self::PAGES_PER_RUN
        );
        $stmt->execute([':old' => $now - self::CHECK_EVERY]);
        $checked = 0;
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $page) {
            if (microtime(true) - $started > self::SECONDS_PER_RUN) {
                break;
            }
            $this->checkPage((int) $page['id'], (string) $page['url'], $now);
            $checked++;
        }
        $reported = $this->report($now);
        return "{$checked} Seiten geprüft, {$reported} Änderungen an Suchmaschinen gemeldet.";
    }

    /** Check one known page now. */
    public function recheck(int $id): bool
    {
        $stmt = $this->pdo->prepare('SELECT url FROM app_seo_page WHERE id = :id');
        $stmt->execute([':id' => $id]);
        $url = $stmt->fetchColumn();
        if ($url === false) {
            return false;
        }
        $this->checkPage($id, (string) $url, time());
        return true;
    }

    /** @return array{sites:list<array<string,mixed>>,pages:list<array<string,mixed>>} */
    public function overview(): array
    {
        $sites = array_map(static fn (array $s): array => [
            'origin' => $s['origin'],
            'name' => $s['name'],
            'indexnowKey' => $s['indexnow_key'],
            'readAt' => $s['read_at'] === null ? null : (int) $s['read_at'],
            'submittedAt' => $s['submitted_at'] === null ? null : (int) $s['submitted_at'],
            'submitError' => $s['submit_error'],
            'issues' => self::decode($s['issues']),
        ], $this->pdo->query('SELECT * FROM app_seo_site ORDER BY name')->fetchAll(PDO::FETCH_ASSOC));
        $pages = array_map(static fn (array $p): array => [
            'id' => (int) $p['id'],
            'origin' => $p['origin'],
            'url' => $p['url'],
            'title' => $p['title'],
            'checkedAt' => $p['checked_at'] === null ? null : (int) $p['checked_at'],
            'scores' => $p['checked_at'] === null ? null : ['seo' => (int) $p['score_seo'], 'geo' => (int) $p['score_geo'], 'aeo' => (int) $p['score_aeo']],
            'issues' => self::decode($p['issues']),
        ], $this->pdo->query('SELECT * FROM app_seo_page ORDER BY url')->fetchAll(PDO::FETCH_ASSOC));
        return ['sites' => $sites, 'pages' => $pages];
    }

    /**
     * Replace the watched sites; pages of a removed one go with it.
     *
     * @param list<array{origin:string,name:string,indexnowKey:string}> $sites validated
     */
    public function saveSites(array $sites): void
    {
        $this->pdo->beginTransaction();
        try {
            $upsert = $this->pdo->prepare(
                'INSERT INTO app_seo_site (origin, name, indexnow_key) VALUES (:o, :n, :k)
                 ON DUPLICATE KEY UPDATE name = :n2, indexnow_key = :k2, submit_error = NULL'
            );
            foreach ($sites as $s) {
                $upsert->execute([':o' => $s['origin'], ':n' => $s['name'], ':k' => $s['indexnowKey'], ':n2' => $s['name'], ':k2' => $s['indexnowKey']]);
            }
            $keep = array_column($sites, 'origin');
            foreach (array_diff($this->pdo->query('SELECT origin FROM app_seo_site')->fetchAll(PDO::FETCH_COLUMN), $keep) as $gone) {
                foreach (['app_seo_page', 'app_seo_site'] as $table) {
                    $this->pdo->prepare("DELETE FROM {$table} WHERE origin = :o")->execute([':o' => $gone]);
                }
            }
            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /** @param array<string,mixed> $site */
    private function readSite(array $site, int $now): void
    {
        $origin = (string) $site['origin'];
        $issues = [];
        $add = static function (string $area, string $level, string $text) use (&$issues): void {
            $issues[] = ['area' => $area, 'level' => $level, 'text' => $text];
        };

        $robots = $this->read($origin . '/robots.txt');
        $sitemaps = [];
        if ($robots === null) {
            $add('seo', 'warn', 'Die robots.txt ist nicht erreichbar.');
        } else {
            preg_match_all('/^\s*sitemap:\s*(\S+)/im', $robots, $m);
            $sitemaps = $m[1];
            if ($sitemaps === []) {
                $add('seo', 'warn', 'Die robots.txt nennt keine Sitemap.');
            }
            $blocked = array_values(array_filter(self::AI_AGENTS, static fn (string $agent): bool => self::isShutOut($robots, $agent)));
            if ($blocked !== []) {
                $add('geo', 'error', 'Die robots.txt sperrt KI-Dienste aus: ' . implode(', ', $blocked) . '.');
            }
            if (self::isShutOut($robots, 'Googlebot')) {
                $add('seo', 'error', 'Die robots.txt sperrt Suchmaschinen aus.');
            }
        }
        if ($this->read($origin . '/llms.txt') === null) {
            $add('geo', 'warn', 'Die llms.txt fehlt. Sie erklärt KI-Diensten, was die Website bietet.');
        }

        $urls = [];
        foreach ($sitemaps === [] ? [$origin . '/sitemap-index.xml'] : $sitemaps as $sitemap) {
            $urls += $this->sitemapUrls($sitemap, $origin, 0);
        }
        if ($urls === []) {
            // Keep the known pages: a site that is down has not lost them.
            $add('seo', 'error', 'Die Sitemap ist nicht lesbar oder leer.');
        } else {
            $insert = $this->pdo->prepare(
                'INSERT INTO app_seo_page (origin, url, url_hash, seen_at, baseline) VALUES (:o, :u, :h, :now, :b)
                 ON DUPLICATE KEY UPDATE seen_at = :now2'
            );
            foreach (array_slice(array_keys($urls), 0, self::MAX_PAGES) as $url) {
                $insert->execute([
                    ':o' => $origin, ':u' => $url, ':h' => hash('sha256', $url), ':now' => $now, ':now2' => $now,
                    ':b' => $site['read_at'] === null ? 1 : 0,
                ]);
            }
            $this->pdo->prepare('DELETE FROM app_seo_page WHERE origin = :o AND seen_at < :now')->execute([':o' => $origin, ':now' => $now]);
        }
        // A first read that found nothing stays a first read.
        $this->pdo->prepare('UPDATE app_seo_site SET read_at = :now, issues = :i WHERE origin = :o')->execute([
            ':now' => $urls === [] && $site['read_at'] === null ? null : $now, ':i' => json_encode($issues, JSON_UNESCAPED_UNICODE), ':o' => $origin,
        ]);
    }

    /** @return array<string,true> page addresses of this site, by address */
    private function sitemapUrls(string $sitemap, string $origin, int $depth): array
    {
        if (!str_starts_with($sitemap, $origin . '/') || $depth > 1) {
            return [];
        }
        $xml = $this->read($sitemap) ?? '';
        preg_match_all('~<loc>\s*([^<\s]+)\s*</loc>~', $xml, $m);
        $locs = array_map(static fn (string $l): string => html_entity_decode($l, ENT_QUOTES | ENT_XML1), $m[1]);
        $urls = [];
        if (preg_match('/<sitemapindex[\s>]/', $xml) === 1) {
            foreach (array_slice($locs, 0, 30) as $child) {
                $urls += $this->sitemapUrls($child, $origin, $depth + 1);
            }
            return $urls;
        }
        foreach ($locs as $url) {
            if (($url === $origin || str_starts_with($url, $origin . '/')) && strlen($url) <= 1000) {
                $urls[$url] = true;
            }
        }
        return $urls;
    }

    private function checkPage(int $id, string $url, int $now): void
    {
        $row = $this->pdo->prepare('SELECT content_hash, baseline, changed_at FROM app_seo_page WHERE id = :id');
        $row->execute([':id' => $id]);
        $old = $row->fetch(PDO::FETCH_ASSOC);
        if ($old === false) {
            return;
        }
        try {
            $answer = ($this->http)($url, null);
            $problem = $answer['status'] === 200 ? null : "Die Seite antwortet mit HTTP {$answer['status']} statt 200, steht aber in der Sitemap.";
        } catch (\Throwable $e) {
            $problem = 'Die Seite ist nicht erreichbar: ' . $e->getMessage();
        }
        if ($problem !== null) {
            $issues = [['area' => 'seo', 'level' => 'error', 'text' => $problem]];
            $this->store($id, $now, $issues, ['seo' => 0, 'geo' => 0, 'aeo' => 0], null, null, $old['changed_at']);
            return;
        }
        $audit = PageAudit::check($url, $answer['body'], $now);
        // First check of a page that was there before we watched: nothing new.
        $changed = $old['content_hash'] === null ? !(bool) $old['baseline'] : $old['content_hash'] !== $audit['hash'];
        $this->store($id, $now, $audit['issues'], $audit['scores'], $audit['title'], $audit['hash'], $changed && $audit['indexable'] ? $now : $old['changed_at']);
    }

    /** @param list<array<string,string>> $issues @param array{seo:int,geo:int,aeo:int} $scores */
    private function store(int $id, int $now, array $issues, array $scores, ?string $title, ?string $hash, mixed $changedAt): void
    {
        $this->pdo->prepare(
            'UPDATE app_seo_page SET checked_at = :now, issues = :i, score_seo = :s, score_geo = :g, score_aeo = :a,
                    title = COALESCE(:t, title), content_hash = COALESCE(:h, content_hash), changed_at = :c WHERE id = :id'
        )->execute([
            ':now' => $now, ':i' => json_encode($issues, JSON_UNESCAPED_UNICODE), ':s' => $scores['seo'], ':g' => $scores['geo'],
            ':a' => $scores['aeo'], ':t' => $title === null ? null : mb_substr($title, 0, 300), ':h' => $hash, ':c' => $changedAt, ':id' => $id,
        ]);
    }

    /** Tell the search engines about new and changed pages. A failure stays pending. */
    private function report(int $now): int
    {
        $reported = 0;
        foreach ($this->pdo->query("SELECT origin, indexnow_key FROM app_seo_site WHERE indexnow_key <> ''")->fetchAll(PDO::FETCH_ASSOC) as $site) {
            $stmt = $this->pdo->prepare('SELECT id, url FROM app_seo_page WHERE origin = :o AND changed_at IS NOT NULL ORDER BY id LIMIT 1000');
            $stmt->execute([':o' => $site['origin']]);
            $urls = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
            if ($urls === []) {
                continue;
            }
            $error = null;
            try {
                $status = ($this->http)(self::INDEXNOW, json_encode([
                    'host' => parse_url($site['origin'], PHP_URL_HOST),
                    'key' => $site['indexnow_key'],
                    'keyLocation' => "{$site['origin']}/{$site['indexnow_key']}.txt",
                    'urlList' => array_values($urls),
                ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES))['status'];
                if ($status !== 200 && $status !== 202) {
                    $error = $status === 403
                        ? 'Der IndexNow-Schlüssel passt nicht zur Datei auf der Website.'
                        : "IndexNow antwortet mit HTTP {$status}.";
                }
            } catch (\Throwable $e) {
                $error = $e->getMessage();
            }
            $this->pdo->prepare('UPDATE app_seo_site SET submitted_at = COALESCE(:now, submitted_at), submit_error = :e WHERE origin = :o')
                ->execute([':now' => $error === null ? $now : null, ':e' => $error === null ? null : mb_substr($error, 0, 300), ':o' => $site['origin']]);
            if ($error === null) {
                $this->pdo->exec('UPDATE app_seo_page SET changed_at = NULL WHERE id IN (' . implode(',', array_map('intval', array_keys($urls))) . ')');
                $reported += count($urls);
            }
        }
        return $reported;
    }

    private function read(string $url): ?string
    {
        try {
            $answer = ($this->http)($url, null);
            return $answer['status'] === 200 ? $answer['body'] : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /** Whether robots.txt keeps this agent off the whole site: its own group, or else `*`. */
    private static function isShutOut(string $robots, string $agent): bool
    {
        $groups = [];
        $current = [];
        $inAgents = false;
        foreach (preg_split('/\R/', $robots) ?: [] as $line) {
            $line = trim((string) preg_replace('/#.*$/', '', $line));
            if (preg_match('/^([a-z-]+)\s*:\s*(.*)$/i', $line, $m) !== 1) {
                continue;
            }
            if (strtolower($m[1]) === 'user-agent') {
                $current = $inAgents ? $current : [];
                $current[] = strtolower($m[2]);
                $groups[strtolower($m[2])] ??= [];
                $inAgents = true;
                continue;
            }
            $inAgents = false;
            foreach ($current as $name) {
                $groups[$name][] = strtolower($m[1]) . ':' . $m[2];
            }
        }
        $rules = $groups[strtolower($agent)] ?? $groups['*'] ?? [];
        return in_array('disallow:/', $rules, true) && !in_array('allow:/', $rules, true);
    }

    /** @return list<array<string,string>> */
    private static function decode(mixed $json): array
    {
        return is_string($json) ? (json_decode($json, true) ?: []) : [];
    }
}
