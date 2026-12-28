<?php
declare(strict_types=1);

namespace Tds\CoreFrontendApi\Seo;

/**
 * What a public page is missing, read from its server HTML exactly as a crawler
 * gets it, in three areas:
 *
 * - `seo`: found and shown well by a search engine
 * - `geo`: usable as a trustworthy source by an AI answer (generative engines)
 * - `aeo`: answers a question directly (snippets, voice, answer boxes)
 *
 * The lengths are the ones `tds-geo-audit` (tds-shared) checks before a release.
 * This runs on the live pages, so it also sees what an editor wrote since.
 *
 * @phpstan-type Issue array{area:'seo'|'geo'|'aeo',level:'error'|'warn'|'hint',text:string}
 */
final class PageAudit
{
    private const COST = ['error' => 25, 'warn' => 10, 'hint' => 4];
    private const ARTICLE = ['Article', 'BlogPosting', 'NewsArticle', 'TechArticle'];

    /** @var list<array{area:string,level:string,text:string}> */
    private array $issues = [];
    private \DOMXPath $x;

    private function __construct(private readonly string $url, private readonly int $now)
    {
    }

    /** @return array{title:string,hash:string,indexable:bool,scores:array{seo:int,geo:int,aeo:int},issues:list<array{area:string,level:string,text:string}>} */
    public static function check(string $url, string $html, ?int $now = null): array
    {
        $audit = new self($url, $now ?? time());
        $doc = new \DOMDocument();
        // The encoding hint: libxml reads HTML as Latin-1 otherwise.
        @$doc->loadHTML('<?xml encoding="utf-8">' . ($html === '' ? '<html></html>' : $html), LIBXML_NOERROR | LIBXML_NOWARNING);
        $audit->x = new \DOMXPath($doc);
        return $audit->run();
    }

    /** @param list<array{area:string,level:string,text:string}> $issues @return array{seo:int,geo:int,aeo:int} */
    public static function scores(array $issues): array
    {
        $scores = ['seo' => 100, 'geo' => 100, 'aeo' => 100];
        foreach ($issues as $issue) {
            $scores[$issue['area']] = max(0, $scores[$issue['area']] - self::COST[$issue['level']]);
        }
        return $scores;
    }

    /** @return array<string,mixed> */
    private function run(): array
    {
        $title = $this->text('//head/title');
        $description = $this->attr('//head/meta[@name="description"]/@content');
        $indexable = stripos($this->attr('//head/meta[@name="robots"]/@content'), 'noindex') === false;
        // The article itself where there is one: teasers around it change without the page changing.
        $main = $this->x->query('//main//article[.//h2 or .//p]')->length === 1 ? '//main//article' : '//main';
        $text = $this->text($main);

        $this->head($title, $description, $indexable);
        $this->body($main, $text);
        $this->structured($main);

        return [
            'title' => $title,
            'hash' => hash('sha256', $title . '|' . $description . '|' . $text),
            'indexable' => $indexable,
            'scores' => self::scores($this->issues),
            'issues' => $this->issues,
        ];
    }

    private function head(string $title, string $description, bool $indexable): void
    {
        if (!$indexable) {
            $this->add('seo', 'error', 'Die Seite steht in der Sitemap, ist aber auf „noindex“ gestellt.');
        }
        $length = mb_strlen($title);
        if ($title === '') {
            $this->add('seo', 'error', 'Der Seitentitel fehlt.');
        } elseif ($length > 65) {
            $this->add('seo', 'warn', "Der Seitentitel hat {$length} Zeichen, Suchmaschinen kürzen ab etwa 65.");
        } elseif ($length < 15) {
            $this->add('seo', 'warn', "Der Seitentitel ist mit {$length} Zeichen sehr kurz.");
        }
        $length = mb_strlen($description);
        if ($description === '') {
            $this->add('seo', 'error', 'Die Meta-Beschreibung fehlt.');
        } elseif ($length < 80 || $length > 160) {
            $this->add('seo', 'warn', "Die Meta-Beschreibung hat {$length} Zeichen, gut sind 80 bis 160.");
        }
        $canonical = $this->attr('//head/link[@rel="canonical"]/@href');
        if ($canonical === '') {
            $this->add('seo', 'error', 'Die Angabe der Hauptadresse (canonical) fehlt.');
        } elseif (rtrim($canonical, '/') !== rtrim($this->url, '/')) {
            $this->add('seo', 'warn', "Die Hauptadresse (canonical) zeigt auf eine andere Seite: {$canonical}");
        }
        if ($this->attr('/html/@lang') === '') {
            $this->add('seo', 'error', 'Die Sprache der Seite ist nicht angegeben.');
        }
        if ($this->attr('//head/meta[@property="og:image"]/@content') === '') {
            $this->add('seo', 'warn', 'Das Vorschaubild für geteilte Links (og:image) fehlt.');
        }
    }

    private function body(string $main, string $text): void
    {
        $h1 = $this->x->query('//body//h1')->length;
        if ($h1 !== 1) {
            $this->add('seo', 'error', $h1 === 0 ? 'Die Hauptüberschrift (h1) fehlt.' : "Die Seite hat {$h1} Hauptüberschriften (h1), richtig ist eine.");
        }
        $noAlt = $this->x->query('//body//img[not(@alt)]')->length;
        if ($noAlt > 0) {
            $this->add('seo', 'warn', $noAlt === 1 ? 'Einem Bild fehlt die Beschreibung (alt).' : "{$noAlt} Bildern fehlt die Beschreibung (alt).");
        }
        $words = $text === '' ? 0 : count(preg_split('/\s+/u', $text) ?: []);
        if ($words < 100) {
            $this->add('geo', 'hint', "Die Seite hat nur {$words} Wörter. Für eine KI-Antwort ist das wenig Stoff.");
        }
    }

    private function structured(string $main): void
    {
        $nodes = [];
        foreach ($this->x->query('//script[@type="application/ld+json"]') as $script) {
            $data = json_decode($script->textContent, true);
            if (!is_array($data)) {
                $this->add('geo', 'error', 'Ein Block strukturierter Daten (JSON-LD) ist beschädigt.');
                continue;
            }
            self::collect($data, $nodes);
        }
        if ($nodes === []) {
            $this->add('geo', 'warn', 'Es gibt keine strukturierten Daten (JSON-LD). KI-Dienste erkennen so schlechter, worum es geht.');
        }
        $has = static fn (string ...$types): array => array_values(array_filter(
            $nodes,
            static fn (array $n): bool => array_intersect((array) ($n['@type'] ?? []), $types) !== [],
        ));
        $path = trim((string) parse_url($this->url, PHP_URL_PATH), '/');
        if ($path !== '' && $path !== 'en' && $has('BreadcrumbList') === []) {
            $this->add('seo', 'hint', 'Der Navigationspfad (Breadcrumb) fehlt in den strukturierten Daten.');
        }

        // The rest only makes sense for a text that explains something.
        $article = $has(...self::ARTICLE)[0] ?? null;
        if ($article === null) {
            return;
        }
        if (($article['author'] ?? []) === []) {
            $this->add('geo', 'warn', 'Der Artikel nennt keinen Autor. Quellen mit Autor gelten als vertrauenswürdiger.');
        }
        $date = strtotime((string) ($article['dateModified'] ?? $article['datePublished'] ?? ''));
        if ($date === false) {
            $this->add('geo', 'warn', 'Der Artikel nennt kein Datum.');
        } elseif ($date < $this->now - 365 * 86400) {
            $this->add('geo', 'hint', 'Der Artikel wurde seit über einem Jahr nicht aktualisiert.');
        }
        $host = (string) parse_url($this->url, PHP_URL_HOST);
        $own = implode('.', array_slice(explode('.', $host), -2));
        $sources = 0;
        foreach ($this->x->query($main . '//a[starts-with(@href, "http")]/@href') as $href) {
            $linked = (string) parse_url($href->nodeValue, PHP_URL_HOST);
            $sources += $linked !== '' && $linked !== $own && !str_ends_with($linked, '.' . $own) ? 1 : 0;
        }
        if ($sources === 0) {
            $this->add('geo', 'hint', 'Der Artikel verweist auf keine fremde Quelle.');
        }
        if ($has('FAQPage', 'Question') === []) {
            $this->add('aeo', 'warn', 'Der Artikel hat keine häufigen Fragen (FAQ).');
        }
        $questions = 0;
        foreach ($this->x->query($main . '//h2 | ' . $main . '//h3') as $heading) {
            $questions += preg_match('/\?\s*$|^\s*(was|wie|warum|wann|wer|wo|welche[rsn]?|wieso|what|how|why|when|who|where|which)\b/iu', $heading->textContent);
        }
        if ($questions === 0) {
            $this->add('aeo', 'hint', 'Keine Zwischenüberschrift ist als Frage formuliert.');
        }
        $first = '';
        foreach ($this->x->query($main . '//p') as $p) {
            if (count(preg_split('/\s+/u', trim($p->textContent)) ?: []) >= 8) {
                $first = trim($p->textContent);
                break;
            }
        }
        if ($first === '' || count(preg_split('/\s+/u', $first) ?: []) > 80) {
            $this->add('aeo', 'warn', 'Der Artikel beginnt nicht mit einer kurzen Antwort (höchstens 80 Wörter).');
        }
    }

    /** @param array<mixed> $data @param list<array<string,mixed>> $nodes */
    private static function collect(array $data, array &$nodes): void
    {
        if (isset($data['@type'])) {
            $nodes[] = $data;
        }
        foreach ($data as $value) {
            if (is_array($value)) {
                self::collect($value, $nodes);
            }
        }
    }

    private function add(string $area, string $level, string $text): void
    {
        $this->issues[] = ['area' => $area, 'level' => $level, 'text' => $text];
    }

    private function text(string $query): string
    {
        $node = $this->x->query($query)->item(0);
        return $node === null ? '' : trim((string) preg_replace('/\s+/u', ' ', $node->textContent));
    }

    private function attr(string $query): string
    {
        return trim((string) $this->x->query($query)->item(0)?->nodeValue);
    }
}
