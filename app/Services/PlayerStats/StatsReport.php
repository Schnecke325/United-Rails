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
        $report['meta'] = [
            'files' => $this->db->table('imported_logs')->count(),
            'sessions' => count($sessions),
            'updated_at' => (new DateTimeImmutable)->setTimezone(new DateTimeZone($this->timezone))->format('Y-m-d H:i'),
        ];

        return $report;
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
