<?php

declare(strict_types=1);

namespace App\Services\PlayerStats;

use App\Services\PlayerStats\Files\RemoteFile;
use App\Services\PlayerStats\Files\ServerFiles;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Holt Logs, Statistikdateien und usercache.json vom Server und schreibt sie
 * in die Datenbank.
 *
 * Ablauf je Lauf:
 *  1. Archivierte Logs (YYYY-MM-DD-N.log.gz), die noch fehlen, einmal einlesen.
 *  2. latest.log jedes Mal neu einlesen, sie wächst ja noch.
 *  3. Sitzungen und Serverläufe aus allen gespeicherten Ereignissen neu
 *     berechnen und abgleichen.
 *  4. usercache.json für Namen, geänderte Statistikdateien für Werte.
 *  5. Dateien der Server-Mod (AFK- und Mitfahrzeit), falls es sie gibt.
 */
final class StatsImporter
{
    private const ARCHIVE = '/^\d{4}-\d{2}-\d{2}-\d+\.log\.gz$/';

    private const LATEST = 'latest.log';

    /** @var list<string> */
    private array $messages = [];

    /** @var array<string, string> Name je UUID aus usercache.json */
    private array $userCache = [];

    public function __construct(
        private readonly ServerFiles $files,
        private readonly ConnectionInterface $db,
        private readonly LogParser $parser,
        private readonly string $logsDirectory,
        private readonly string $worldDirectory,
        private readonly string $usercacheFile,
        private readonly string $modDirectory = '/unitedrails-stats',
    ) {}

    /** @return list<string> Meldungen für die Ausgabe auf der Konsole */
    public function run(): array
    {
        $this->messages = [];

        $this->importLogs();
        $this->rebuild();
        $this->importUserCache();
        $this->importStatsFiles();
        $this->importModData();

        Cache::forget(StatsReport::CACHE_KEY);

        return $this->messages;
    }

    private function importLogs(): void
    {
        $files = $this->files->list($this->logsDirectory);
        $known = $this->db->table('imported_logs')
            ->where('complete', true)
            ->get(['filename', 'size'])
            ->map(fn ($row) => substr($row->filename, 0, 10).'|'.$row->size)
            ->flip();

        $new = 0;
        foreach ($files as $file) {
            if ($file->name === self::LATEST) {
                continue;
            }
            if (! preg_match(self::ARCHIVE, $file->name) || $file->size === 0) {
                continue;
            }
            // Die Nummer am Ende wandert, wenn neue Archive dazukommen. Datum
            // und Größe zusammen erkennen eine Datei trotzdem wieder.
            if ($known->has(substr($file->name, 0, 10).'|'.$file->size)) {
                continue;
            }
            if ($this->importLog($file, complete: true)) {
                $new++;
            }
        }

        $latest = collect($files)->first(fn (RemoteFile $f) => $f->name === self::LATEST);
        if ($latest !== null) {
            $this->importLog($latest, complete: false);
        }

        $this->messages[] = "Logs: {$new} neue Archivdateien, latest.log ".($latest ? 'gelesen' : 'nicht gefunden').'.';
    }

    private function importLog(RemoteFile $file, bool $complete): bool
    {
        $path = rtrim($this->logsDirectory, '/').'/'.$file->name;
        try {
            $raw = $this->files->read($path);
        } catch (Throwable $e) {
            $this->messages[] = "Übersprungen: {$file->name} ({$e->getMessage()})";

            return false;
        }

        $content = str_ends_with($file->name, '.gz') ? Gzip::decode($raw) : $raw;
        $firstLine = strtok($content, "\n");
        if ($firstLine === false || trim($firstLine) === '') {
            return false;
        }
        $identity = sha1(rtrim($firstLine, "\r"));

        $existing = $this->db->table('imported_logs')->where('identity', $identity)->first();
        if ($existing !== null && $existing->complete) {
            // Schon vollständig da, etwa unter anderer Nummer. Nur merken.
            $this->db->table('imported_logs')->where('id', $existing->id)
                ->update(['filename' => $file->name, 'size' => $file->size, 'updated_at' => now()]);

            return false;
        }

        $parsed = $this->parser->parse($content);
        if ($parsed->isEmpty()) {
            return false;
        }

        $this->db->transaction(function () use ($existing, $identity, $file, $complete, $parsed) {
            $values = [
                'filename' => $file->name,
                'size' => $file->size,
                'first_at' => $parsed->firstTime,
                'last_at' => $parsed->lastTime,
                'complete' => $complete,
                'updated_at' => now(),
            ];
            if ($existing === null) {
                $id = $this->db->table('imported_logs')->insertGetId($values + [
                    'identity' => $identity,
                    'created_at' => now(),
                ]);
            } else {
                $id = $existing->id;
                $this->db->table('imported_logs')->where('id', $id)->update($values);
                $this->db->table('log_events')->where('imported_log_id', $id)->delete();
            }

            $rows = array_map(fn (LogEvent $e) => [
                'imported_log_id' => $id,
                'type' => $e->type,
                'occurred_at' => $e->time,
                'name' => $e->name,
                'uuid' => $e->uuid,
            ], $parsed->events);
            foreach (array_chunk($rows, 500) as $chunk) {
                $this->db->table('log_events')->insert($chunk);
            }
        });

        return true;
    }

    /** Sitzungen und Serverläufe aus den gespeicherten Ereignissen. */
    private function rebuild(): void
    {
        $builder = new SessionBuilder;
        $utc = new DateTimeZone('UTC');
        $time = fn ($v) => $v === null ? null : new DateTimeImmutable((string) $v, $utc);

        $logs = $this->db->table('imported_logs')->orderBy('first_at')->get();
        foreach ($logs as $log) {
            $events = $this->db->table('log_events')
                ->where('imported_log_id', $log->id)
                ->orderBy('occurred_at')->orderBy('id')
                ->get()
                ->map(fn ($e) => new LogEvent($e->type, $time($e->occurred_at), $e->name, $e->uuid))
                ->all();
            $builder->add(new ParsedLog($events, $time($log->first_at), $time($log->last_at)));
        }

        $sessions = $builder->sessions();
        $now = now();

        $this->db->transaction(function () use ($builder, $sessions, $now) {
            // Spieler
            $seen = [];
            foreach ($sessions as $s) {
                $first = $seen[$s->uuid]['first'] ?? $s->start;
                $last = $seen[$s->uuid]['last'] ?? $s->start;
                $end = $s->end ?? $s->start;
                $seen[$s->uuid] = ['first' => min($first, $s->start), 'last' => max($last, $end)];
            }
            $names = $builder->names();
            foreach ($seen as $uuid => $t) {
                $this->upsertPlayer($uuid, $names[$uuid] ?? null, $t['first'], $t['last']);
            }

            // Sitzungen: abgleichen, damit spätere Zusatzdaten (afk_seconds)
            // an bestehenden Zeilen erhalten bleiben.
            $rows = array_map(fn (PlaySession $s) => [
                'player_uuid' => $s->uuid,
                'started_at' => $s->start,
                'ended_at' => $s->end,
                'duration' => $s->end === null ? null : $s->seconds(),
                'end_reason' => $s->endReason,
                'created_at' => $now,
                'updated_at' => $now,
            ], $sessions);
            foreach (array_chunk($rows, 500) as $chunk) {
                $this->db->table('play_sessions')->upsert(
                    $chunk,
                    ['player_uuid', 'started_at'],
                    ['ended_at', 'duration', 'end_reason', 'updated_at'],
                );
            }
            $this->db->table('play_sessions')->where('updated_at', '<', $now)->delete();

            $this->db->table('server_runs')->delete();
            $runs = array_map(fn ($r) => [
                'started_at' => $r['start'],
                'ended_at' => $r['end'],
                'end_reason' => $r['end_reason'],
                'created_at' => $now,
                'updated_at' => $now,
            ], $builder->runs());
            foreach (array_chunk($runs, 500) as $chunk) {
                $this->db->table('server_runs')->insert($chunk);
            }
        });

        $open = count(array_filter($sessions, fn (PlaySession $s) => $s->isOpen()));
        $this->messages[] = 'Sitzungen: '.count($sessions).", davon {$open} gerade online. Serverläufe: ".count($builder->runs()).'.';
    }

    private function importUserCache(): void
    {
        try {
            $names = (new UserCacheParser)->parse($this->files->read($this->usercacheFile));
        } catch (Throwable) {
            $this->messages[] = 'usercache.json nicht lesbar, Namen nur aus den Logs.';

            return;
        }

        $updated = 0;
        foreach ($this->db->table('players')->whereNull('name')->pluck('uuid') as $uuid) {
            if (isset($names[$uuid])) {
                $this->db->table('players')->where('uuid', $uuid)->update(['name' => $names[$uuid], 'updated_at' => now()]);
                $updated++;
            }
        }
        $this->userCache = $names;
        $this->messages[] = 'usercache.json: '.count($names)." Einträge gelesen, {$updated} Namen ergänzt.";
    }

    private function importStatsFiles(): void
    {
        $directory = rtrim($this->worldDirectory, '/').'/stats';
        $recorded = $this->db->table('player_stats')
            ->where('source', 'stats')
            ->groupBy('player_uuid')
            ->selectRaw('player_uuid, max(recorded_at) as recorded_at')
            ->pluck('recorded_at', 'player_uuid');

        $parser = new StatsFileParser;
        $updated = 0;
        foreach ($this->files->list($directory) as $file) {
            if (! preg_match('/^([0-9a-f-]{36})\.json$/', $file->name, $m)) {
                continue;
            }
            $uuid = $m[1];
            $known = isset($recorded[$uuid]) ? new DateTimeImmutable((string) $recorded[$uuid], new DateTimeZone('UTC')) : null;
            if ($known !== null && $file->modifiedAt !== null && $file->modifiedAt <= $known) {
                continue;
            }

            try {
                $values = $parser->parse($this->files->read($directory.'/'.$file->name));
            } catch (Throwable) {
                continue;
            }
            if ($values === null) {
                continue;
            }

            $at = $file->modifiedAt ?? new DateTimeImmutable;
            $this->upsertPlayer($uuid, $this->userCache[$uuid] ?? null, null, null);
            $rows = [];
            foreach ($values as $key => $value) {
                $rows[] = [
                    'player_uuid' => $uuid,
                    'source' => 'stats',
                    'key' => $key,
                    'value' => $value,
                    'recorded_at' => $at,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }
            $this->db->table('player_stats')->upsert($rows, ['player_uuid', 'source', 'key'], ['value', 'recorded_at', 'updated_at']);
            $updated++;
        }

        $this->messages[] = "Statistikdateien: {$updated} aktualisiert.";
    }

    /**
     * Sitzungen aus der Server-Mod. Fertige Tagesdateien werden einmal gelesen,
     * die des laufenden Tags und online.json bei jedem Lauf.
     */
    private function importModData(): void
    {
        $directory = rtrim($this->modDirectory, '/');
        try {
            $files = $this->files->list($directory);
        } catch (Throwable) {
            $files = [];
        }
        if ($files === []) {
            $this->messages[] = 'Server-Mod: keine Daten gefunden.';

            return;
        }

        $known = $this->db->table('imported_mod_files')->pluck('size', 'filename');
        $parser = new ModSessionParser;
        $rows = 0;
        foreach ($files as $file) {
            if (! preg_match('/^sessions-\d{4}-\d{2}-\d{2}\.jsonl$/', $file->name)) {
                continue;
            }
            if (isset($known[$file->name]) && (int) $known[$file->name] === $file->size) {
                continue;
            }
            try {
                $sessions = $parser->parseLines($this->files->read($directory.'/'.$file->name));
            } catch (Throwable $e) {
                $this->messages[] = "Übersprungen: {$file->name} ({$e->getMessage()})";

                continue;
            }
            $this->storeModSessions($sessions, overwrite: true);
            $this->db->table('imported_mod_files')->upsert(
                [['filename' => $file->name, 'size' => $file->size, 'created_at' => now(), 'updated_at' => now()]],
                ['filename'],
                ['size', 'updated_at'],
            );
            $rows += count($sessions);
        }

        // Laufende Sitzungen. Was nicht mehr in online.json steht, ist entweder
        // inzwischen fertig (dann oben überschrieben) oder veraltet.
        $online = [];
        if (collect($files)->contains(fn (RemoteFile $f) => $f->name === 'online.json')) {
            try {
                $online = $parser->parseOnline($this->files->read($directory.'/online.json'));
            } catch (Throwable) {
                $online = [];
            }
        }
        $this->db->table('mod_sessions')->where('end_reason', 'open')->delete();
        $this->storeModSessions($online, overwrite: false);

        $this->applyAfkToPlaySessions();
        $this->storeModTotals();

        $this->messages[] = "Server-Mod: {$rows} Sitzungen neu, ".count($online).' gerade online.';
    }

    /** @param  list<array<string, mixed>>  $sessions */
    private function storeModSessions(array $sessions, bool $overwrite): void
    {
        $now = now();
        foreach ($sessions as $s) {
            $name = $s['name'];
            unset($s['name']);
            $s['created_at'] = $now;
            $s['updated_at'] = $now;
            $this->upsertPlayer($s['player_uuid'], $name, null, null);
            if ($overwrite) {
                $this->db->table('mod_sessions')->upsert([$s], ['player_uuid', 'started_at'], [
                    'ended_at', 'end_reason', 'active_seconds', 'afk_seconds', 'ride_active_seconds', 'ride_afk_seconds', 'updated_at',
                ]);
            } else {
                $this->db->table('mod_sessions')->insertOrIgnore([$s]);
            }
        }
    }

    /**
     * Überträgt die AFK-Zeit auf die passende Sitzung aus den Logs: gleicher
     * Spieler, Beginn höchstens zwei Minuten auseinander.
     */
    private function applyAfkToPlaySessions(): void
    {
        $utc = new DateTimeZone('UTC');
        $since = (new DateTimeImmutable('now', $utc))->modify('-3 days');
        $targets = $this->db->table('play_sessions')
            ->where(fn ($q) => $q->whereNull('afk_seconds')->orWhereNull('ended_at')->orWhere('started_at', '>=', $since))
            ->get(['id', 'player_uuid', 'started_at']);
        if ($targets->isEmpty()) {
            return;
        }

        $mod = [];
        $rows = $this->db->table('mod_sessions')
            ->whereIn('player_uuid', $targets->pluck('player_uuid')->unique()->all())
            ->get(['player_uuid', 'started_at', 'afk_seconds']);
        foreach ($rows as $row) {
            $mod[$row->player_uuid][] = [(new DateTimeImmutable((string) $row->started_at, $utc))->getTimestamp(), (int) $row->afk_seconds];
        }

        foreach ($targets as $t) {
            $start = (new DateTimeImmutable((string) $t->started_at, $utc))->getTimestamp();
            $best = null;
            foreach ($mod[$t->player_uuid] ?? [] as [$modStart, $afk]) {
                $gap = abs($modStart - $start);
                if ($gap <= 120 && ($best === null || $gap < $best[0])) {
                    $best = [$gap, $afk];
                }
            }
            if ($best !== null) {
                $this->db->table('play_sessions')->where('id', $t->id)->update(['afk_seconds' => $best[1]]);
            }
        }
    }

    /** Summen je Spieler über alle Mod-Sitzungen, als Quelle "mod" in player_stats. */
    private function storeModTotals(): void
    {
        $now = now();
        $totals = $this->db->table('mod_sessions')
            ->groupBy('player_uuid')
            ->selectRaw('player_uuid, sum(active_seconds) as active_seconds, sum(afk_seconds) as afk_seconds, sum(ride_active_seconds) as ride_active_seconds, sum(ride_afk_seconds) as ride_afk_seconds, max(ended_at) as recorded_at')
            ->get();
        foreach ($totals as $t) {
            $rows = [];
            foreach (['active_seconds', 'afk_seconds', 'ride_active_seconds', 'ride_afk_seconds'] as $key) {
                $rows[] = [
                    'player_uuid' => $t->player_uuid,
                    'source' => 'mod',
                    'key' => $key,
                    'value' => (int) $t->{$key},
                    'recorded_at' => $t->recorded_at,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            $this->db->table('player_stats')->upsert($rows, ['player_uuid', 'source', 'key'], ['value', 'recorded_at', 'updated_at']);
        }
    }

    private function upsertPlayer(string $uuid, ?string $name, ?DateTimeImmutable $first, ?DateTimeImmutable $last): void
    {
        $row = $this->db->table('players')->where('uuid', $uuid)->first();
        if ($row === null) {
            $this->db->table('players')->insert([
                'uuid' => $uuid,
                'name' => $name,
                'first_seen' => $first,
                'last_seen' => $last,
                'hidden' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return;
        }

        $update = ['updated_at' => now()];
        if ($name !== null) {
            $update['name'] = $name;
        }
        if ($first !== null) {
            $update['first_seen'] = $first;
        }
        if ($last !== null) {
            $update['last_seen'] = $last;
        }
        $this->db->table('players')->where('uuid', $uuid)->update($update);
    }
}
