<?php

declare(strict_types=1);

namespace App\Services\PlayerStats;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\Cache;

/**
 * Fertige Auswertung für die Statistikseite, aus der Datenbank berechnet und
 * einige Minuten im Datei-Cache gehalten. Der Import leert den Cache.
 */
final class StatsReport
{
    public const CACHE_KEY = 'player-stats.report';

    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly int $cacheMinutes,
        private readonly int $rangeDays,
        private readonly string $timezone,
    ) {}

    /** @return array<string, mixed>|null null, solange noch nichts importiert ist */
    public function get(): ?array
    {
        return Cache::remember(self::CACHE_KEY, now()->addMinutes($this->cacheMinutes), fn () => $this->build());
    }

    /** @return array<string, mixed>|null */
    public function build(): ?array
    {
        $utc = new DateTimeZone('UTC');
        $time = fn ($v) => $v === null ? null : new DateTimeImmutable((string) $v, $utc);

        $range = $this->db->table('imported_logs')->selectRaw('min(first_at) as first_at, max(last_at) as last_at')->first();
        if ($range === null || $range->first_at === null) {
            return null;
        }

        $to = $time($range->last_at);
        $from = $time($range->first_at);
        if ($this->rangeDays > 0) {
            $from = max($from, $to->modify("-{$this->rangeDays} days"));
        }

        $players = $this->db->table('players')->get(['uuid', 'name', 'hidden']);
        $names = [];
        $hidden = [];
        foreach ($players as $p) {
            if ($p->name !== null) {
                $names[$p->uuid] = $p->name;
            }
            if ($p->hidden) {
                $hidden[] = $p->uuid;
            }
        }

        $sessions = $this->db->table('play_sessions')
            ->where(fn ($q) => $q->whereNull('ended_at')->orWhere('ended_at', '>=', $from))
            ->orderBy('started_at')
            ->get()
            ->map(fn ($s) => new PlaySession($s->player_uuid, $names[$s->player_uuid] ?? '', $time($s->started_at), $time($s->ended_at), $s->end_reason))
            ->all();

        $runs = $this->db->table('server_runs')
            ->where(fn ($q) => $q->whereNull('ended_at')->orWhere('ended_at', '>=', $from))
            ->orderBy('started_at')
            ->get()
            ->map(fn ($r) => ['start' => max($time($r->started_at), $from), 'end' => $time($r->ended_at), 'end_reason' => $r->end_reason])
            ->all();

        $report = (new StatsCalculator($sessions, $names, $from, $to, $this->timezone))
            ->withHidden($hidden)
            ->withRuns($runs)
            ->report();

        $report['stats_files'] = $this->statsValues($names, $hidden);
        $report['mod'] = $this->modValues($from, $names, $hidden);
        $report['meta'] = [
            'files' => $this->db->table('imported_logs')->count(),
            'sessions' => count($sessions),
            'updated_at' => (new DateTimeImmutable)->setTimezone(new DateTimeZone($this->timezone))->format('Y-m-d H:i'),
        ];

        return $report;
    }

    /**
     * Aktive Zeit, AFK-Zeit und Mitfahrzeit aus der Server-Mod im Zeitraum.
     * null, solange die Mod noch nichts geliefert hat.
     *
     * @param  array<string, string>  $names
     * @param  list<string>  $hidden
     * @return array<string, mixed>|null
     */
    private function modValues(DateTimeImmutable $from, array $names, array $hidden): ?array
    {
        $since = $this->db->table('mod_sessions')->min('started_at');
        if ($since === null) {
            return null;
        }

        $keys = ['active_seconds', 'afk_seconds', 'ride_active_seconds', 'ride_afk_seconds'];
        $rows = $this->db->table('mod_sessions')
            ->where('ended_at', '>=', $from)
            ->groupBy('player_uuid')
            ->selectRaw('player_uuid, count(*) as sessions, '.implode(', ', array_map(fn ($k) => "sum({$k}) as {$k}", $keys)))
            ->get();

        $total = array_fill_keys($keys, 0);
        $players = [];
        foreach ($rows as $row) {
            $values = [];
            foreach ($keys as $key) {
                $values[$key] = (int) $row->{$key};
                $total[$key] += $values[$key];
            }
            if (in_array($row->player_uuid, $hidden, true)) {
                continue;
            }
            $players[] = ['uuid' => $row->player_uuid, 'name' => $names[$row->player_uuid] ?? '', 'sessions' => (int) $row->sessions] + $values;
        }
        usort($players, fn ($a, $b) => $b['active_seconds'] <=> $a['active_seconds']);

        $local = (new DateTimeImmutable((string) $since, new DateTimeZone('UTC')))->setTimezone(new DateTimeZone($this->timezone));

        return ['since' => $local->format('d.m.Y'), 'total' => $total, 'players' => $players];
    }

    /**
     * Werte je Spieler und Quelle. Heute nur "stats", später auch eine Mod.
     *
     * @param  array<string, string>  $names
     * @param  list<string>  $hidden
     * @return list<array<string, mixed>>
     */
    private function statsValues(array $names, array $hidden): array
    {
        $byPlayer = [];
        $rows = $this->db->table('player_stats')->whereNotIn('player_uuid', $hidden)->get();
        foreach ($rows as $row) {
            $byPlayer[$row->player_uuid]['uuid'] = $row->player_uuid;
            $byPlayer[$row->player_uuid]['name'] = $names[$row->player_uuid] ?? null;
            $key = $row->source === 'stats' ? $row->key : $row->source.'.'.$row->key;
            $byPlayer[$row->player_uuid][$key] = (int) $row->value;
        }

        return array_values($byPlayer);
    }
}
