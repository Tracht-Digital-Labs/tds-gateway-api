<?php
declare(strict_types=1);

namespace Tds\CoreFrontendApi\Jobs;

use PDO;
use Tds\Frontend\Contract\ScheduledJob;

/**
 * Runs the work that is due: the modules' jobs and the ones created in the panel.
 *
 * The host starts no process of its own, so somebody has to call {@see tick()}
 * often: the gateway after ordinary requests, and a "fetch this URL" task on
 * `/jobs/tick`. A tick only does what is due, so calling it too often is free.
 *
 * A job is claimed with one UPDATE that also moves `next_run` on, so two ticks
 * at once never run it twice, missed slots collapse into one run, and a run that
 * dies is not repeated at once. The lease keeps the next slot from starting
 * while a run is still going.
 */
final class JobRunner
{
    /** Ticks closer together than this do nothing. */
    private const TICK_GAP = 20;
    /** No new job starts after this many seconds of one tick. */
    private const TICK_BUDGET = 40;
    private const URL_SECONDS = 30;

    /** @param array<string,ScheduledJob> $jobs by id */
    public function __construct(private readonly PDO $pdo, private readonly array $jobs)
    {
    }

    /**
     * @param 'request'|'extern' $source who called
     * @return int jobs run
     */
    public function tick(string $source, ?int $now = null): int
    {
        $now ??= time();
        $this->pdo->prepare('INSERT IGNORE INTO app_job_tick (source, at) VALUES (:s, 0)')->execute([':s' => $source]);
        $beat = $this->pdo->prepare('UPDATE app_job_tick SET at = :now WHERE source = :s AND at <= :old');
        $beat->execute([':now' => $now, ':s' => $source, ':old' => $now - self::TICK_GAP]);
        if ($beat->rowCount() === 0) {
            return 0;
        }
        $this->sync($now);

        $due = $this->pdo->prepare(
            'SELECT * FROM app_job WHERE enabled = 1 AND next_run <= :now AND (lease_until IS NULL OR lease_until < :now2)
             ORDER BY next_run, id LIMIT 50'
        );
        $due->execute([':now' => $now, ':now2' => $now]);
        $started = microtime(true);
        $ran = 0;
        foreach ($due->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if (microtime(true) - $started > self::TICK_BUDGET) {
                break;
            }
            if ($this->isKnown($row) && $this->run($row, false, $now + (int) (microtime(true) - $started))) {
                $ran++;
            }
        }
        return $ran;
    }

    /** Run one job now, due or not. False when it is unknown or already running. */
    public function runNow(int $id): bool
    {
        $this->sync(time());
        $row = $this->find($id);
        return $row !== null && $this->isKnown($row) && $this->run($row, true, time());
    }

    /** @return array<string,mixed>|null */
    public function find(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM app_job WHERE id = :id');
        $stmt->execute([':id' => $id]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** @return list<array<string,mixed>> every job as the panel shows it */
    public function all(): array
    {
        $now = time();
        $this->sync($now);
        $out = [];
        foreach ($this->pdo->query('SELECT * FROM app_job ORDER BY job_key IS NULL, id')->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if (!$this->isKnown($row)) {
                continue; // its module is not part of this build
            }
            $job = $this->jobs[$row['job_key'] ?? ''] ?? null;
            $running = $row['lease_until'] !== null && (int) $row['lease_until'] >= $now;
            $out[] = [
                'id' => (int) $row['id'],
                'custom' => $job === null,
                'title' => $job->title ?? (string) $row['title'],
                'description' => $job->description ?? '',
                'url' => $row['url'],
                'schedule' => $row['schedule'] ?? $job?->schedule,
                'defaultSchedule' => $job?->schedule,
                'enabled' => (bool) $row['enabled'],
                'nextRun' => self::int($row['next_run']),
                'running' => $running,
                'lastStarted' => self::int($row['last_started']),
                'lastFinished' => self::int($row['last_finished']),
                // A run that never reported back failed as well.
                'lastOk' => $running || $row['last_started'] === null ? null : (bool) $row['last_ok'],
                'lastMessage' => $running ? null : ($row['last_message'] ?? ($row['last_started'] === null ? null : 'Der Lauf wurde abgebrochen.')),
            ];
        }
        return $out;
    }

    /** @return array{request:?int,extern:?int} when each caller last ticked */
    public function heartbeat(): array
    {
        $at = $this->pdo->query('SELECT source, at FROM app_job_tick')->fetchAll(PDO::FETCH_KEY_PAIR);
        return ['request' => self::int($at['request'] ?? null), 'extern' => self::int($at['extern'] ?? null)];
    }

    /**
     * Store what the panel sends. `schedule` is a cron expression, '' for once
     * at `runAt`, or null for the module's default.
     *
     * @param array{title?:string,url?:string,schedule:?string,runAt?:?int,enabled:bool} $data validated
     */
    public function save(?int $id, array $data): int
    {
        $row = $id === null ? null : $this->find($id);
        $job = $this->jobs[$row['job_key'] ?? ''] ?? null;
        $schedule = $data['schedule'];
        $next = null;
        if ($data['enabled']) {
            $next = $schedule === ''
                ? ($data['runAt'] ?? null)
                : CronSchedule::parse($schedule ?? $job?->schedule ?? '')->next(time());
        }
        $values = [
            ':title' => $job === null ? (string) ($data['title'] ?? '') : '',
            ':url' => $job === null ? (string) ($data['url'] ?? '') : null,
            ':schedule' => $schedule,
            ':enabled' => (int) $data['enabled'],
            ':next' => $next,
        ];
        if ($row === null) {
            $this->pdo->prepare(
                'INSERT INTO app_job (title, url, schedule, enabled, next_run) VALUES (:title, :url, :schedule, :enabled, :next)'
            )->execute($values);
            return (int) $this->pdo->lastInsertId();
        }
        $this->pdo->prepare(
            'UPDATE app_job SET title = :title, url = :url, schedule = :schedule, enabled = :enabled, next_run = :next WHERE id = :id'
        )->execute($values + [':id' => $id]);
        return (int) $id;
    }

    /** Only a job created in the panel can go; a module's can be switched off. */
    public function delete(int $id): bool
    {
        $stmt = $this->pdo->prepare('DELETE FROM app_job WHERE id = :id AND job_key IS NULL');
        $stmt->execute([':id' => $id]);
        return $stmt->rowCount() === 1;
    }

    /** Give every declared job its row; a new one is due at once. */
    private function sync(int $now): void
    {
        $known = $this->pdo->query('SELECT job_key FROM app_job WHERE job_key IS NOT NULL')->fetchAll(PDO::FETCH_COLUMN);
        $insert = $this->pdo->prepare('INSERT IGNORE INTO app_job (job_key, next_run) VALUES (:key, :next)');
        foreach (array_diff(array_keys($this->jobs), $known) as $key) {
            $insert->execute([':key' => $key, ':next' => CronSchedule::parse($this->jobs[$key]->schedule)->next($now)]);
        }
    }

    /** @param array<string,mixed> $row */
    private function isKnown(array $row): bool
    {
        return $row['job_key'] === null || isset($this->jobs[$row['job_key']]);
    }

    /** @param array<string,mixed> $row */
    private function run(array $row, bool $forced, int $now): bool
    {
        $job = $this->jobs[$row['job_key'] ?? ''] ?? null;
        $seconds = $job->maxSeconds ?? self::URL_SECONDS;
        $schedule = $row['schedule'] ?? $job?->schedule ?? '';
        $due = $row['next_run'] !== null && (int) $row['next_run'] <= $now;
        // Running a job by hand leaves its next slot alone.
        $next = $due
            ? ($schedule === '' ? null : CronSchedule::parse($schedule)->next($now))
            : self::int($row['next_run']);
        $lease = $now + $seconds + 60;

        $claim = $this->pdo->prepare(
            'UPDATE app_job SET lease_until = :lease, last_started = :now, last_finished = NULL, last_ok = NULL,
                    last_message = NULL, next_run = :next, enabled = :enabled
              WHERE id = :id AND (lease_until IS NULL OR lease_until < :now2) AND next_run <=> :seen'
            . ($forced ? '' : ' AND enabled = 1')
        );
        $claim->execute([
            ':lease' => $lease, ':now' => $now, ':now2' => $now, ':next' => $next, ':id' => $row['id'], ':seen' => $row['next_run'],
            // A job that ran once is done.
            ':enabled' => $schedule === '' && $due ? 0 : (int) $row['enabled'],
        ]);
        if ($claim->rowCount() !== 1) {
            return false;
        }

        @set_time_limit($seconds + 30);
        try {
            $message = $job !== null ? ($job->run)() : self::fetch((string) $row['url']);
            $ok = true;
        } catch (\Throwable $e) {
            $ok = false;
            $message = $e->getMessage();
            error_log('[tds-core] job ' . ($row['job_key'] ?? '#' . $row['id']) . ' failed: ' . $message);
        }
        // Not when the lease ran out and somebody else has the job by now.
        $this->pdo->prepare(
            'UPDATE app_job SET lease_until = NULL, last_finished = :end, last_ok = :ok, last_message = :message
              WHERE id = :id AND lease_until = :lease'
        )->execute([
            ':end' => time(), ':ok' => (int) $ok, ':message' => mb_substr(mb_scrub($message), 0, 500),
            ':id' => $row['id'], ':lease' => $lease,
        ]);
        return true;
    }

    private static function fetch(string $url): string
    {
        $answer = UrlFetch::get($url, self::URL_SECONDS - 10);
        if ($answer['status'] < 200 || $answer['status'] > 299) {
            throw new \RuntimeException("Die Adresse antwortet mit HTTP {$answer['status']}.");
        }
        return "HTTP {$answer['status']} nach {$answer['ms']} ms.";
    }

    private static function int(mixed $value): ?int
    {
        return $value === null ? null : (int) $value;
    }
}
