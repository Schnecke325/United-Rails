<?php

declare(strict_types=1);

namespace App\Services\PlayerStats;

/**
 * Liest die usercache.json aus dem Hauptordner des Servers. Sie ordnet
 * UUIDs Namen zu, auch für Spieler, die in den vorhandenen Logs fehlen.
 */
final class UserCacheParser
{
    /** @return array<string, string> Name je UUID */
    public function parse(string $json): array
    {
        $data = json_decode($json, true);
        if (! is_array($data)) {
            return [];
        }

        $names = [];
        foreach ($data as $entry) {
            if (is_array($entry) && is_string($entry['uuid'] ?? null) && is_string($entry['name'] ?? null)) {
                $names[strtolower($entry['uuid'])] = $entry['name'];
            }
        }

        return $names;
    }
}
