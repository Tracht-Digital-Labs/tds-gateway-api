<?php
declare(strict_types=1);

namespace Tds\Ext\Analytics\Domain;

use Tds\Ext\Analytics\Support\Clock;
use Tds\Ext\Analytics\Support\Paths;
use Tds\Ext\Analytics\Support\Sites;

/**
 * The dashboard's payloads, assembled from {@see Metrics} pairs. No SQL here:
 * a report is a composition of definitions that also drive the roll-up.
 */
final class Reports
{
    private const TOP = 50;

    /** Visits with a measured time a page needs in the ranking by time: one forgotten tab is not a favourite. */
    private const MIN_TIMED = 3;

    private const EMPTY_ROW = [
        'pageviews' => 0, 'visits' => 0, 'timed' => 0, 'timeMs' => 0, 'avgTimeMs' => null,
        'entries' => 0, 'exits' => 0, 'exitRate' => null, 'bounceRate' => null,
    ];

    public function __construct(private readonly Metrics $metrics)
    {
    }

    /** @return array<string, mixed> */
    public function overview(string $from, string $to, ?string $site): array
    {
        $now = $this->totals($from, $to, $site);
        [$prevFrom, $prevTo] = self::previous($from, $to);
        $prev = $this->totals($prevFrom, $prevTo, $site);

        return [
            'range' => ['from' => $from, 'to' => $to, 'previousFrom' => $prevFrom, 'previousTo' => $prevTo],
            'totals' => $now,
            'previous' => $prev,
            'series' => $this->series($from, $to, $site),
        ];
    }

    /** @return array<string, mixed> */
    public function summary(string $today, ?string $site): array
    {
        $from = Clock::addDays($today, -6);
        return [
            'range' => ['from' => $from, 'to' => $today],
            'totals' => $this->totals($from, $today, $site),
            'series' => $this->series($from, $today, $site),
        ];
    }

    /**
     * The ranking: one row per site and page, best first.
     *
     * @return array<string, mixed>
     */
    public function pages(string $from, string $to, ?string $site, string $sort = 'views', int $limit = self::TOP): array
    {
        [$prevFrom, $prevTo] = self::previous($from, $to);
        $rows = [];
        foreach ($site !== null ? [$site] : array_keys(Sites::ALL) as $s) {
            $before = $this->perPath('pageviews.path', $prevFrom, $prevTo, $s);
            foreach ($this->pageRows($from, $to, $s) as $path => $row) {
                $rows[] = ['site' => $s, 'path' => (string) $path, ...$row, 'previousPageviews' => $before[$path] ?? 0];
            }
        }
        $rows = self::ranked($rows, $sort);
        return ['pages' => array_slice($rows, 0, $limit), 'total' => count($rows), 'sort' => $sort, 'minTimed' => self::MIN_TIMED];
    }

    /**
     * Everything about one page.
     *
     * @return array<string, mixed>
     */
    public function page(string $from, string $to, string $site, string $path): array
    {
        $path = Paths::canonical($path);
        [$prevFrom, $prevTo] = self::previous($from, $to);
        $all = $this->pageRows($from, $to, $site);
        $now = $all[$path] ?? self::EMPTY_ROW;

        $ranked = self::ranked(array_map(static fn (string|int $p, array $r): array => ['path' => (string) $p, ...$r], array_keys($all), $all), 'views');
        $position = array_search($path, array_column($ranked, 'path'), true);

        $spellings = $path === '/' ? ['/'] : [$path, $path . '/'];
        $views = $this->metrics->byDay('pageviews.path', $spellings, $from, $to, $site);
        $visits = $this->metrics->byDay('visits.path', $spellings, $from, $to, $site);
        $series = [];
        for ($d = $from; $d <= $to; $d = Clock::addDays($d, 1)) {
            $series[] = ['day' => $d, 'visits' => $visits[$d] ?? 0, 'pageviews' => $views[$d] ?? 0];
        }

        $of = fn (string $pair): array => self::list($this->valuesOf($pair, $path, $from, $to, $site), 15);
        $depth = $this->valuesOf('scroll.path', $path, $from, $to, $site);
        $share = static fn (int $count): float => $now['pageviews'] > 0 ? round(min(1, $count / $now['pageviews']), 4) : 0.0;
        $sections = $this->metrics->counts('sections.path', $from, $to, $site);
        $reached = [];
        foreach ($sections as $key => $count) {
            [$p, $id] = array_pad(explode('#', (string) $key, 2), 2, '');
            if (Paths::canonical($p) === $path) {
                $reached[$id] = ($reached[$id] ?? 0) + $count;
            }
        }
        arsort($reached);

        return [
            'path' => $path,
            'url' => Sites::originOf($site) . $path,
            'range' => ['from' => $from, 'to' => $to, 'previousFrom' => $prevFrom, 'previousTo' => $prevTo],
            'totals' => $now,
            'previous' => $this->pageRows($prevFrom, $prevTo, $site)[$path] ?? self::EMPTY_ROW,
            'rank' => $position === false ? null : $position + 1,
            'ranked' => count($ranked),
            'series' => $series,
            'reached' => array_combine(['25', '50', '75', '100'], array_map(static fn (int $m): float => $share($depth[$m] ?? 0), [25, 50, 75, 100])),
            'sections' => array_map(static fn (array $s): array => [...$s, 'share' => $share($s['count'])], self::list($reached, 25)),
            'channel' => $of('channel.path'),
            'ref' => $of('ref.path'),
            'country' => $of('country.path'),
            'device' => $of('device.path'),
            'cta' => $of('cta.path'),
            'outbound' => $of('outbound.path'),
        ];
    }

    /** @return array<string, mixed> */
    public function scroll(string $from, string $to, ?string $site): array
    {
        $views = $this->metrics->counts('pageviews.path', $from, $to, $site);
        $depth = [];
        foreach ($this->metrics->counts('scroll.path', $from, $to, $site) as $key => $count) {
            [$pct, $path] = array_pad(explode('|', (string) $key, 2), 2, '');
            $depth[$path][(int) $pct] = $count;
        }
        $sections = [];
        foreach ($this->metrics->counts('sections.path', $from, $to, $site) as $key => $count) {
            [$path, $id] = array_pad(explode('#', (string) $key, 2), 2, '');
            $sections[$path][] = ['id' => $id, 'count' => $count];
        }

        $rows = [];
        foreach (array_slice($views, 0, self::TOP, true) as $path => $pv) {
            $path = (string) $path;
            if ($path === '' || $pv <= 0) {
                continue;
            }
            $reached = [];
            foreach ([25, 50, 75, 100] as $m) {
                $reached[(string) $m] = round(min(1, ($depth[$path][$m] ?? 0) / $pv), 4);
            }
            $secs = array_map(
                static fn (array $s): array => ['id' => $s['id'], 'count' => $s['count'], 'share' => round(min(1, $s['count'] / $pv), 4)],
                $sections[$path] ?? [],
            );
            // Page order is the reading order: the section most people reach
            // comes first, which for a long page is also the top of it.
            usort($secs, static fn (array $a, array $b): int => $b['count'] <=> $a['count']);
            $rows[] = ['path' => $path, 'pageviews' => $pv, 'reached' => $reached, 'sections' => $secs];
        }
        return ['pages' => $rows];
    }

    /** @return array<string, mixed> */
    public function sources(string $from, string $to, ?string $site): array
    {
        $out = [];
        foreach (array_keys(Metrics::SESSION_DIMS) as $dim) {
            $out[$dim] = self::list($this->metrics->counts('visits.' . $dim, $from, $to, $site), 25);
        }
        return $out;
    }

    /** @return array<string, mixed> */
    public function clicks(string $from, string $to, ?string $site): array
    {
        return [
            'cta' => self::list($this->metrics->counts('clicks.cta', $from, $to, $site), self::TOP),
            'outbound' => self::list($this->metrics->counts('clicks.outbound', $from, $to, $site), self::TOP),
        ];
    }

    /** @return array<string, mixed> */
    public function forms(string $from, string $to, ?string $site): array
    {
        $started = $this->metrics->counts('forms.start', $from, $to, $site);
        $submitted = $this->metrics->counts('forms.submit', $from, $to, $site);
        $fields = [];
        foreach ($this->metrics->counts('forms.abandon', $from, $to, $site) as $key => $count) {
            [$form, $field] = array_pad(explode('|', (string) $key, 2), 2, '');
            $fields[$form][] = ['field' => $field, 'count' => $count];
        }
        $rows = [];
        foreach (array_unique(array_merge(array_keys($started), array_keys($submitted))) as $form) {
            $form = (string) $form;
            $st = $started[$form] ?? 0;
            $sub = $submitted[$form] ?? 0;
            $abandonedBy = $fields[$form] ?? [];
            $abandoned = array_sum(array_column($abandonedBy, 'count'));
            $rows[] = [
                'form' => $form,
                'started' => $st,
                'submitted' => $sub,
                'abandoned' => $abandoned,
                'conversion' => $st > 0 ? round(min(1, $sub / $st), 4) : null,
                'abandonedAt' => $abandonedBy,
            ];
        }
        usort($rows, static fn (array $a, array $b): int => $b['started'] <=> $a['started']);
        return ['forms' => $rows];
    }

    /** @return array<string, array<string, int|float|null>> path → its numbers */
    private function pageRows(string $from, string $to, string $site): array
    {
        $of = fn (string $pair): array => $this->perPath($pair, $from, $to, $site);
        $views = $of('pageviews.path');
        $visits = $of('visits.path');
        $time = $of('duration.path');
        $timed = $of('timed.path');
        $entries = $of('entries.path');
        $exits = $of('exits.path');
        $bounces = $of('bounces.path');

        $rows = [];
        foreach (array_keys($views + $entries) as $path) {
            $pv = $views[$path] ?? 0;
            $en = $entries[$path] ?? 0;
            $n = $timed[$path] ?? 0;
            $rows[$path] = [
                'pageviews' => $pv,
                'visits' => $visits[$path] ?? 0,
                'timed' => $n,
                'timeMs' => $time[$path] ?? 0,
                'avgTimeMs' => $n > 0 ? (int) round(($time[$path] ?? 0) / $n) : null,
                'entries' => $en,
                'exits' => $exits[$path] ?? 0,
                'exitRate' => $pv > 0 ? round(($exits[$path] ?? 0) / $pv, 4) : null,
                'bounceRate' => $en > 0 ? round(($bounces[$path] ?? 0) / $en, 4) : null,
            ];
        }
        return $rows;
    }

    /** @return array<string, int> canonical path → count */
    private function perPath(string $pair, string $from, string $to, string $site): array
    {
        $out = [];
        foreach ($this->metrics->counts($pair, $from, $to, $site) as $path => $count) {
            if ((string) $path !== '') {
                $path = Paths::canonical((string) $path);
                $out[$path] = ($out[$path] ?? 0) + $count;
            }
        }
        return $out;
    }

    /** @return array<string, int> the values of a "value|path" pair on one page */
    private function valuesOf(string $pair, string $path, string $from, string $to, string $site): array
    {
        $out = [];
        foreach ($this->metrics->counts($pair, $from, $to, $site) as $key => $count) {
            [$value, $p] = array_pad(explode('|', (string) $key, 2), 2, '');
            if (Paths::canonical($p) === $path) {
                $out[$value] = ($out[$value] ?? 0) + $count;
            }
        }
        arsort($out);
        return $out;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private static function ranked(array $rows, string $sort): array
    {
        $by = ['views' => 'pageviews', 'time' => 'avgTimeMs', 'entries' => 'entries'][$sort];
        $rows = array_filter($rows, static fn (array $r): bool => $sort === 'time' ? $r['timed'] >= self::MIN_TIMED : $r[$by] > 0);
        usort($rows, static fn (array $a, array $b): int => $b[$by] <=> $a[$by] ?: $b['pageviews'] <=> $a['pageviews'] ?: strcmp($a['path'], $b['path']));
        return $rows;
    }

    /** @return array{0: string, 1: string} the equally long window before this one */
    private static function previous(string $from, string $to): array
    {
        $span = (int) ((new \DateTimeImmutable($to))->diff(new \DateTimeImmutable($from))->days) + 1;
        return [Clock::addDays($from, -$span), Clock::addDays($from, -1)];
    }

    /** @return array<string, int|float|null> */
    private function totals(string $from, string $to, ?string $site): array
    {
        $visits = $this->metrics->total('visits.all', $from, $to, $site);
        $bounces = $this->metrics->total('bounces.all', $from, $to, $site);
        $duration = $this->metrics->total('duration.all', $from, $to, $site);
        return [
            'visits' => $visits,
            'visitors' => $this->metrics->total('visitors.all', $from, $to, $site),
            'returning' => $this->metrics->total('returning.all', $from, $to, $site),
            'pageviews' => $this->metrics->total('pageviews.all', $from, $to, $site),
            'bounceRate' => $visits > 0 ? round($bounces / $visits, 4) : null,
            'avgDurationMs' => $visits > 0 ? (int) round($duration / $visits) : null,
        ];
    }

    /** @return list<array{day: string, visits: int, pageviews: int}> one row per day, zeros filled */
    private function series(string $from, string $to, ?string $site): array
    {
        $visits = $this->metrics->counts('visits.day', $from, $to, $site);
        $views = $this->metrics->counts('pageviews.day', $from, $to, $site);
        $out = [];
        for ($d = $from; $d <= $to; $d = Clock::addDays($d, 1)) {
            $out[] = ['day' => $d, 'visits' => $visits[$d] ?? 0, 'pageviews' => $views[$d] ?? 0];
        }
        return $out;
    }

    /**
     * @param array<string, int> $counts
     * @return list<array{key: string, count: int}>
     */
    private static function list(array $counts, int $limit): array
    {
        $out = [];
        foreach (array_slice($counts, 0, $limit, true) as $k => $c) {
            $out[] = ['key' => (string) $k, 'count' => $c];
        }
        return $out;
    }
}
