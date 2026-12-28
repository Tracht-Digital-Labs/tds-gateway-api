<?php
declare(strict_types=1);

namespace Tds\CoreFrontendApi\Jobs;

/**
 * A five-field cron expression (minute, hour, day, month, weekday) in Berlin
 * time. Knows `*`, numbers, lists, ranges and steps; weekday 0 and 7 are Sunday.
 * As in cron, a restricted day AND a restricted weekday mean "either".
 *
 * A time the clock skips in spring is skipped that day.
 */
final class CronSchedule
{
    private const RANGES = [[0, 59], [0, 23], [1, 31], [1, 12], [0, 7]];

    /** @param list<array<int,true>> $fields */
    private function __construct(
        private readonly array $fields,
        private readonly bool $anyDay,
        private readonly bool $anyWeekday,
    ) {
    }

    /** @throws \InvalidArgumentException with a German message */
    public static function parse(string $expression): self
    {
        $parts = preg_split('/\s+/', trim($expression)) ?: [];
        if (count($parts) !== 5) {
            throw new \InvalidArgumentException('Ein Zeitplan braucht fünf Angaben: Minute, Stunde, Tag, Monat, Wochentag.');
        }
        $fields = [];
        foreach ($parts as $i => $part) {
            $fields[] = self::field($part, ...self::RANGES[$i]);
        }
        if (isset($fields[4][7])) {
            $fields[4][0] = true;
        }
        $schedule = new self($fields, str_starts_with($parts[2], '*'), str_starts_with($parts[4], '*'));
        if ($schedule->next(time()) === null) {
            throw new \InvalidArgumentException('Diesen Tag gibt es nicht, der Zeitplan würde nie laufen.');
        }
        return $schedule;
    }

    /** The first due minute after `$after` (Unix seconds); null when there is none in the next years. */
    public function next(int $after): ?int
    {
        $zone = new \DateTimeZone('Europe/Berlin');
        $t = intdiv($after, 60) * 60 + 60;
        $end = $after + 9 * 366 * 86400; // 29 February can be eight years away
        while ($t < $end) {
            $d = (new \DateTimeImmutable('@' . $t))->setTimezone($zone);
            if (!$this->dayMatches($d)) {
                $t = $d->modify('tomorrow')->getTimestamp();
                continue;
            }
            if (!isset($this->fields[1][(int) $d->format('G')])) {
                $t += (60 - (int) $d->format('i')) * 60;
                continue;
            }
            if (!isset($this->fields[0][(int) $d->format('i')])) {
                $t += 60;
                continue;
            }
            return $t;
        }
        return null;
    }

    private function dayMatches(\DateTimeImmutable $d): bool
    {
        if (!isset($this->fields[3][(int) $d->format('n')])) {
            return false;
        }
        $day = isset($this->fields[2][(int) $d->format('j')]);
        $weekday = isset($this->fields[4][(int) $d->format('w')]);
        return $this->anyDay || $this->anyWeekday ? $day && $weekday : $day || $weekday;
    }

    /** @return array<int,true> */
    private static function field(string $text, int $min, int $max): array
    {
        $values = [];
        foreach (explode(',', $text) as $item) {
            if (preg_match('~^(?:\*|(\d{1,2})(?:-(\d{1,2}))?)(?:/(\d{1,2}))?$~', $item, $m, PREG_UNMATCHED_AS_NULL) !== 1) {
                throw new \InvalidArgumentException("„{$item}“ ist keine gültige Zeitangabe.");
            }
            $step = (int) ($m[3] ?? 1);
            $from = (int) ($m[1] ?? $min);
            // "5/10" counts on from 5, as cron does.
            $to = (int) ($m[2] ?? ($m[1] === null || $m[3] !== null ? $max : $from));
            if ($step < 1 || $from < $min || $to > $max || $from > $to) {
                throw new \InvalidArgumentException("„{$item}“ liegt außerhalb von {$min} bis {$max}.");
            }
            for ($v = $from; $v <= $to; $v += $step) {
                $values[$v] = true;
            }
        }
        return $values;
    }
}
