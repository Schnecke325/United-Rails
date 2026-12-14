<?php

declare(strict_types=1);

namespace App\Services\PlayerStats;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Wertet Sitzungen aus. Alle Ergebnisse sind in deutscher Zeit
 * (Europe/Berlin, mit Sommerzeit) eingeteilt.
 *
 * Grundlage ist eine Minutenreihe "Spieler gleichzeitig online" über den
 * ganzen Zeitraum. Zeiten ohne laufenden Server zählen als 0 Spieler.
 */
final class StatsCalculator
{
    private readonly DateTimeZone $tz;

    /** @var list<PlaySession> */
    private array $sessions;

    private int $fromMinute;

    private int $toMinute;

    /** @var array<int, int> Spieler online je Minute ab */
    private array $online = [];

    /** @var array<int, array{date: string, week: string, month: string, weekday: int, hour: int}> je Stunde ab Start */
    private array $hours = [];

    /** @var array<string, string> */
    private array $names;

    /** @var list<array{start: DateTimeImmutable, end: DateTimeImmutable|null, end_reason: string|null}> */
    private array $runs = [];

    /** @var array<string, true> UUIDs, die nicht namentlich erscheinen */
    private array $hidden = [];

    /**
     * Ausgeblendete Spieler zählen in Summen und Schnitten mit, erscheinen
     * aber in keiner Rangliste und keinem Hinweis mit Namen.
     *
     * @param  list<string>  $uuids
     */
    public function withHidden(array $uuids): self
    {
        $this->hidden = array_fill_keys($uuids, true);

        return $this;
    }

    /** @param  list<array{start: DateTimeImmutable, end: DateTimeImmutable|null, end_reason: string|null}>  $runs */
    public function withRuns(array $runs): self
    {
        $this->runs = $runs;

        return $this;
    }

    /**
     * @param  list<PlaySession>  $sessions
     * @param  array<string, string>  $names  Name je UUID
     */
    public function __construct(
        array $sessions,
        array $names,
        private readonly DateTimeImmutable $from,
        private readonly DateTimeImmutable $to,
        string $timezone = 'Europe/Berlin',
    ) {
        $this->tz = new DateTimeZone($timezone);
        $this->names = $names;
        $this->sessions = $sessions;
        $this->fromMinute = intdiv($from->getTimestamp(), 3600) * 60;
        $this->toMinute = intdiv($to->getTimestamp(), 60);
        $this->buildTimeline();
    }

    /** @return array<string, mixed> */
    public function report(): array
    {
        return [
            'range' => [
                'from' => $this->local($this->from),
                'to' => $this->local($this->to),
            ],
            'online_now' => $this->onlineNow(),
            'average_online' => [
                'day' => $this->averageBy('date'),
                'week' => $this->averageBy('week'),
                'month' => $this->averageBy('month'),
            ],
            'peak' => $this->peak(),
            'distinct_players' => [
                'day' => $this->distinctBy('date'),
                'week' => $this->distinctBy('week'),
                'month' => $this->distinctBy('month'),
            ],
            'new_players_per_week' => $this->newPlayersPerWeek(),
            'playtime' => [
                'total' => $this->playtimeRanking(null),
                'week' => $this->playtimeRanking('week'),
                'month' => $this->playtimeRanking('month'),
            ],
            'longest_per_day' => $this->longestPerDay(),
            'longest_sessions' => $this->longestSessions(10),
            'active_days' => $this->activeDays(),
            'heatmap' => $this->heatmap(),
            'hour_curve' => $this->hourCurve(),
            'top_hour_per_week' => $this->topHourPerWeek(),
            'end_reasons' => $this->endReasons(),
            'players_by' => $this->playersBy(),
            'uptime' => $this->uptime(),
        ];
    }

    private function buildTimeline(): void
    {
        $length = max(0, $this->toMinute - $this->fromMinute);
        $diff = array_fill(0, $length + 1, 0);

        foreach ($this->sessions as $s) {
            [$a, $b] = $this->minuteSpan($s);
            if ($b <= $a) {
                continue;
            }
            $diff[$a]++;
            $diff[$b]--;
        }

        $running = 0;
        for ($i = 0; $i < $length; $i++) {
            $running += $diff[$i];
            $this->online[$i] = $running;
        }

        $hourCount = intdiv($length + 59, 60);
        for ($h = 0; $h < $hourCount; $h++) {
            $t = (new DateTimeImmutable('@'.(($this->fromMinute + $h * 60) * 60)))->setTimezone($this->tz);
            $this->hours[$h] = [
                'date' => $t->format('Y-m-d'),
                'week' => $t->format('o-\WW'),
                'month' => $t->format('Y-m'),
                'weekday' => (int) $t->format('N'),
                'hour' => (int) $t->format('G'),
            ];
        }
    }

    /** @return array{0: int, 1: int} Minutenindex von/bis, auf den Zeitraum begrenzt */
    private function minuteSpan(PlaySession $s): array
    {
        $length = $this->toMinute - $this->fromMinute;
        $a = intdiv($s->start->getTimestamp(), 60) - $this->fromMinute;
        $b = intdiv(($s->end ?? $this->to)->getTimestamp(), 60) - $this->fromMinute;

        return [max(0, min($length, $a)), max(0, min($length, $b))];
    }

    private function bucket(int $minute, string $key): string|int
    {
        return $this->hours[intdiv($minute, 60)][$key];
    }

    /** @return array<string, float> */
    private function averageBy(string $key): array
    {
        $sum = [];
        $count = [];
        foreach ($this->online as $m => $n) {
            $b = $this->bucket($m, $key);
            $sum[$b] = ($sum[$b] ?? 0) + $n;
            $count[$b] = ($count[$b] ?? 0) + 1;
        }

        $out = [];
        foreach ($sum as $b => $s) {
            $out[$b] = round($s / $count[$b], 2);
        }

        return $out;
    }

    /** @return array{count: int, at: string|null, players: list<string>} */
    private function peak(): array
    {
        // Genau, nicht minutenweise: alle Beitritte und Abgänge der Reihe nach.
        $points = [];
        foreach ($this->sessions as $s) {
            $points[] = [$s->start->getTimestamp(), 1, $s];
            $points[] = [($s->end ?? $this->to)->getTimestamp(), -1, $s];
        }
        usort($points, fn ($x, $y) => [$x[0], $x[1]] <=> [$y[0], $y[1]]);

        $current = [];
        $best = 0;
        $bestAt = null;
        $bestPlayers = [];
        foreach ($points as [$t, $delta, $s]) {
            if ($delta === 1) {
                $current[spl_object_id($s)] = $s->uuid;
            } else {
                unset($current[spl_object_id($s)]);
            }
            $count = count(array_unique($current));
            if ($count > $best) {
                $best = $count;
                $bestAt = $t;
                $bestPlayers = array_values(array_unique($current));
            }
        }

        return [
            'count' => $best,
            'at' => $bestAt === null ? null : $this->local(new DateTimeImmutable('@'.$bestAt)),
            'players' => array_values(array_map(fn ($u) => $this->name($u), array_filter($bestPlayers, fn ($u) => ! isset($this->hidden[$u])))),
        ];
    }

    /** @return array<string, int> */
    private function distinctBy(string $key): array
    {
        $seen = [];
        foreach ($this->sessions as $s) {
            foreach ($this->sessionBuckets($s, $key) as $b => $_) {
                $seen[$b][$s->uuid] = true;
            }
        }
        ksort($seen);

        return array_map('count', $seen);
    }

    /** @return array<string, list<string>> */
    private function newPlayersPerWeek(): array
    {
        $first = [];
        foreach ($this->sessions as $s) {
            if (! isset($first[$s->uuid]) || $s->start < $first[$s->uuid]) {
                $first[$s->uuid] = $s->start;
            }
        }

        $out = [];
        foreach ($first as $uuid => $t) {
            if (isset($this->hidden[$uuid])) {
                continue;
            }
            $out[$t->setTimezone($this->tz)->format('o-\WW')][] = $this->name($uuid);
        }
        ksort($out);

        return $out;
    }

    /**
     * Spielzeit je Spieler, bei $key je Woche oder Monat aufgeteilt.
     *
     * @return array<string, list<array{name: string, seconds: int}>>|list<array{name: string, seconds: int}>
     */
    private function playtimeRanking(?string $key): array
    {
        $totals = [];
        foreach ($this->sessions as $s) {
            if (isset($this->hidden[$s->uuid])) {
                continue;
            }
            if ($key === null) {
                $totals['all'][$s->uuid] = ($totals['all'][$s->uuid] ?? 0) + $s->seconds($this->to);

                continue;
            }
            foreach ($this->sessionBuckets($s, $key) as $b => $minutes) {
                $totals[$b][$s->uuid] = ($totals[$b][$s->uuid] ?? 0) + $minutes * 60;
            }
        }
        ksort($totals);

        $rank = function (array $byUuid): array {
            arsort($byUuid);
            $list = [];
            foreach ($byUuid as $uuid => $sec) {
                $list[] = ['name' => $this->name($uuid), 'seconds' => $sec];
            }

            return $list;
        };

        if ($key === null) {
            return $rank($totals['all'] ?? []);
        }

        return array_map($rank, $totals);
    }

    /** @return array<string, array{name: string, seconds: int}> */
    private function longestPerDay(): array
    {
        $perDay = [];
        foreach ($this->visibleSessions() as $s) {
            foreach ($this->sessionBuckets($s, 'date') as $day => $minutes) {
                $perDay[$day][$s->uuid] = ($perDay[$day][$s->uuid] ?? 0) + $minutes * 60;
            }
        }
        ksort($perDay);

        $out = [];
        foreach ($perDay as $day => $byUuid) {
            arsort($byUuid);
            $uuid = array_key_first($byUuid);
            $out[$day] = ['name' => $this->name($uuid), 'seconds' => $byUuid[$uuid]];
        }

        return $out;
    }

    /** @return list<array{name: string, start: string, end: string|null, seconds: int, end_reason: string|null}> */
    private function longestSessions(int $limit): array
    {
        $sessions = $this->visibleSessions();
        usort($sessions, fn ($a, $b) => $b->seconds($this->to) <=> $a->seconds($this->to));

        return array_map(fn (PlaySession $s) => [
            'name' => $this->name($s->uuid),
            'start' => $this->local($s->start),
            'end' => $s->end === null ? null : $this->local($s->end),
            'seconds' => $s->seconds($this->to),
            'end_reason' => $s->endReason,
        ], array_slice($sessions, 0, $limit));
    }

    /** @return list<array{name: string, days: int}> */
    private function activeDays(): array
    {
        $days = [];
        foreach ($this->visibleSessions() as $s) {
            foreach ($this->sessionBuckets($s, 'date') as $day => $_) {
                $days[$s->uuid][$day] = true;
            }
        }

        $out = [];
        foreach ($days as $uuid => $set) {
            $out[] = ['name' => $this->name($uuid), 'days' => count($set)];
        }
        usort($out, fn ($a, $b) => $b['days'] <=> $a['days']);

        return $out;
    }

    /** @return array<int, array<int, float>> Wochentag (1 = Montag) → Stunde → Ø Spieler */
    private function heatmap(): array
    {
        $sum = [];
        $count = [];
        foreach ($this->online as $m => $n) {
            $h = $this->hours[intdiv($m, 60)];
            $sum[$h['weekday']][$h['hour']] = ($sum[$h['weekday']][$h['hour']] ?? 0) + $n;
            $count[$h['weekday']][$h['hour']] = ($count[$h['weekday']][$h['hour']] ?? 0) + 1;
        }

        $out = [];
        for ($d = 1; $d <= 7; $d++) {
            for ($h = 0; $h < 24; $h++) {
                $c = $count[$d][$h] ?? 0;
                $out[$d][$h] = $c === 0 ? 0.0 : round($sum[$d][$h] / $c, 2);
            }
        }

        return $out;
    }

    /** @return array<int, float> Stunde → Ø Spieler über alle Tage */
    private function hourCurve(): array
    {
        $sum = array_fill(0, 24, 0);
        $count = array_fill(0, 24, 0);
        foreach ($this->online as $m => $n) {
            $hour = $this->hours[intdiv($m, 60)]['hour'];
            $sum[$hour] += $n;
            $count[$hour]++;
        }

        return array_map(fn ($s, $c) => $c === 0 ? 0.0 : round($s / $c, 2), $sum, $count);
    }

    /** @return array<string, array{hour: int, average: float}> */
    private function topHourPerWeek(): array
    {
        $sum = [];
        $count = [];
        foreach ($this->online as $m => $n) {
            $h = $this->hours[intdiv($m, 60)];
            $sum[$h['week']][$h['hour']] = ($sum[$h['week']][$h['hour']] ?? 0) + $n;
            $count[$h['week']][$h['hour']] = ($count[$h['week']][$h['hour']] ?? 0) + 1;
        }
        ksort($sum);

        $out = [];
        foreach ($sum as $week => $byHour) {
            $best = null;
            foreach ($byHour as $hour => $s) {
                $avg = $s / $count[$week][$hour];
                if ($best === null || $avg > $best['average']) {
                    $best = ['hour' => $hour, 'average' => round($avg, 2)];
                }
            }
            $out[$week] = $best;
        }

        return $out;
    }

    /**
     * Wer zu welchen Zeiten online war, in Minuten je Spieler. Für die
     * Hinweise beim Überfahren der Diagramme.
     *
     * @return array{hour: array<int, array<string, int>>, slot: array<string, array<string, int>>, day: array<string, array<string, int>>}
     */
    private function playersBy(): array
    {
        $out = ['hour' => [], 'slot' => [], 'day' => []];
        foreach ($this->visibleSessions() as $s) {
            [$a, $b] = $this->minuteSpan($s);
            $name = $this->name($s->uuid);
            for ($m = $a; $m < $b;) {
                $end = min($b, (intdiv($m, 60) + 1) * 60);
                $h = $this->hours[intdiv($m, 60)];
                $min = $end - $m;
                $slot = $h['weekday'].'-'.$h['hour'];
                $out['hour'][$h['hour']][$name] = ($out['hour'][$h['hour']][$name] ?? 0) + $min;
                $out['slot'][$slot][$name] = ($out['slot'][$slot][$name] ?? 0) + $min;
                $out['day'][$h['date']][$name] = ($out['day'][$h['date']][$name] ?? 0) + $min;
                $m = $end;
            }
        }
        foreach ($out as &$group) {
            foreach ($group as &$byName) {
                arsort($byName);
            }
        }

        return $out;
    }

    /**
     * Laufzeit des Servers. Zwischen zwei Läufen ist der Server aus, nach
     * einem sauberen Stopp sicher, nach einem Lauf ohne Stopp-Zeile ist das
     * nicht sicher: Es kann ein Absturz sein oder eine verlorene Logdatei.
     *
     * @return array<string, mixed>
     */
    private function uptime(): array
    {
        if ($this->runs === []) {
            return [];
        }

        $length = $this->toMinute - $this->fromMinute;
        $state = array_fill(0, $length, 'unknown');
        $span = function (DateTimeImmutable $a, DateTimeImmutable $b) use ($length): array {
            return [
                max(0, min($length, intdiv($a->getTimestamp(), 60) - $this->fromMinute)),
                max(0, min($length, intdiv($b->getTimestamp(), 60) - $this->fromMinute)),
            ];
        };

        $restarts = [];
        $crashes = [];
        $downtimes = [];
        $longest = null;
        foreach ($this->runs as $i => $run) {
            $end = $run['end'] ?? $this->to;
            [$a, $b] = $span($run['start'], $end);
            for ($m = $a; $m < $b; $m++) {
                $state[$m] = 'up';
            }
            $sec = $end->getTimestamp() - $run['start']->getTimestamp();
            if ($longest === null || $sec > $longest['seconds']) {
                $longest = ['start' => $this->local($run['start']), 'end' => $this->local($end), 'seconds' => $sec];
            }

            $next = $this->runs[$i + 1] ?? null;
            if ($run['end'] === null || $next === null) {
                continue;
            }
            $day = $this->local($next['start']);
            $gap = $next['start']->getTimestamp() - $run['end']->getTimestamp();
            if ($run['end_reason'] === PlaySession::END_STOP) {
                [$x, $y] = $span($run['end'], $next['start']);
                for ($m = $x; $m < $y; $m++) {
                    $state[$m] = 'down';
                }
                $restarts[] = substr($day, 0, 10);
                if ($gap > 600) {
                    $downtimes[] = ['from' => $this->local($run['end']), 'to' => $day, 'seconds' => $gap, 'kind' => 'stop'];
                }
            } else {
                $crashes[] = substr($day, 0, 10);
                $downtimes[] = ['from' => $this->local($run['end']), 'to' => $day, 'seconds' => $gap, 'kind' => 'unclear'];
            }
        }

        $perDay = [];
        foreach ($state as $m => $s) {
            $d = $this->hours[intdiv($m, 60)]['date'];
            $perDay[$d][$s] = ($perDay[$d][$s] ?? 0) + 1;
        }
        $days = [];
        foreach ($perDay as $d => $c) {
            $days[$d] = [
                'up' => $c['up'] ?? 0,
                'down' => $c['down'] ?? 0,
                'unknown' => $c['unknown'] ?? 0,
                'restarts' => count(array_keys($restarts, $d, true)),
                'crashes' => count(array_keys($crashes, $d, true)),
            ];
        }

        $counts = array_count_values($state);
        $known = ($counts['up'] ?? 0) + ($counts['down'] ?? 0);

        return [
            'percent' => $known === 0 ? null : round(100 * ($counts['up'] ?? 0) / $known, 2),
            'up_minutes' => $counts['up'] ?? 0,
            'down_minutes' => $counts['down'] ?? 0,
            'unknown_minutes' => $counts['unknown'] ?? 0,
            'starts' => count($this->runs),
            'restarts' => count($restarts),
            'unclear_ends' => count($crashes),
            'longest_run' => $longest,
            'running_since' => end($this->runs)['end'] === null ? $this->local(end($this->runs)['start']) : null,
            'days' => $days,
            'downtimes' => $downtimes,
        ];
    }

    /** @return array<string, int> */
    private function endReasons(): array
    {
        $out = [];
        foreach ($this->sessions as $s) {
            $key = $s->endReason ?? 'online';
            $out[$key] = ($out[$key] ?? 0) + 1;
        }

        return $out;
    }

    /** @return list<string> */
    private function onlineNow(): array
    {
        $now = [];
        foreach ($this->visibleSessions() as $s) {
            if ($s->isOpen()) {
                $now[] = $this->name($s->uuid);
            }
        }

        return $now;
    }

    /**
     * Minuten einer Sitzung je Zeitabschnitt (Tag, Woche, Monat).
     *
     * @return array<string, int>
     */
    private function sessionBuckets(PlaySession $s, string $key): array
    {
        [$a, $b] = $this->minuteSpan($s);
        $out = [];
        if ($b <= $a) {
            // Sehr kurze Sitzung: zählt für den Abschnitt, aber ohne Minuten.
            $out[(string) $this->bucket(min($a, max(0, count($this->online) - 1)), $key)] = 0;

            return $out;
        }
        for ($m = $a; $m < $b;) {
            $hourEnd = min($b, (intdiv($m, 60) + 1) * 60);
            $bucket = (string) $this->bucket($m, $key);
            $out[$bucket] = ($out[$bucket] ?? 0) + ($hourEnd - $m);
            $m = $hourEnd;
        }

        return $out;
    }

    /** @return list<PlaySession> */
    private function visibleSessions(): array
    {
        return array_values(array_filter($this->sessions, fn (PlaySession $s) => ! isset($this->hidden[$s->uuid])));
    }

    private function name(string $uuid): string
    {
        return $this->names[$uuid] ?? substr($uuid, 0, 8);
    }

    private function local(DateTimeImmutable $t): string
    {
        return $t->setTimezone($this->tz)->format('Y-m-d H:i');
    }
}
