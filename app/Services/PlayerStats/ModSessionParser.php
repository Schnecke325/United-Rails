<?php

declare(strict_types=1);

namespace App\Services\PlayerStats;

use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * Liest die Dateien der Server-Mod.
 *
 * sessions-YYYY-MM-DD.jsonl: eine JSON-Zeile je beendeter Sitzung.
 * online.json: {"sessions": [...]} mit den gerade laufenden Sitzungen.
 *
 * Kaputte Zeilen werden übersprungen, etwa eine halb geschriebene letzte Zeile.
 */
final class ModSessionParser
{
    /** @return list<array<string, mixed>> */
    public function parseLines(string $content): array
    {
        $rows = [];
        foreach (preg_split('/\r?\n/', $content) ?: [] as $line) {
            if (trim($line) === '') {
                continue;
            }
            $row = $this->row(json_decode($line, true), null);
            if ($row !== null) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    /** @return list<array<string, mixed>> */
    public function parseOnline(string $content): array
    {
        $data = json_decode($content, true);
        $rows = [];
        foreach (is_array($data) && is_array($data['sessions'] ?? null) ? $data['sessions'] : [] as $entry) {
            $row = $this->row($entry, 'open');
            if ($row !== null) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    /** @return array<string, mixed>|null */
    private function row(mixed $d, ?string $reason): ?array
    {
        if (! is_array($d) || ! is_string($d['uuid'] ?? null) || ! preg_match('/^[0-9a-f-]{36}$/', $d['uuid'])) {
            return null;
        }
        try {
            $utc = new DateTimeZone('UTC');
            $start = (new DateTimeImmutable((string) ($d['start'] ?? '')))->setTimezone($utc);
            $end = (new DateTimeImmutable((string) ($d['end'] ?? '')))->setTimezone($utc);
        } catch (Throwable) {
            return null;
        }
        if (! isset($d['start'], $d['end'])) {
            return null;
        }
        $seconds = fn (string $key) => max(0, (int) ($d[$key] ?? 0));

        return [
            'player_uuid' => $d['uuid'],
            'name' => is_string($d['name'] ?? null) ? substr($d['name'], 0, 16) : null,
            'started_at' => $start,
            'ended_at' => $end,
            'end_reason' => $reason ?? substr((string) ($d['end_reason'] ?? 'logout'), 0, 8),
            'active_seconds' => $seconds('active_s'),
            'afk_seconds' => $seconds('afk_s'),
            'ride_active_seconds' => $seconds('ride_active_s'),
            'ride_afk_seconds' => $seconds('ride_afk_s'),
        ];
    }
}
