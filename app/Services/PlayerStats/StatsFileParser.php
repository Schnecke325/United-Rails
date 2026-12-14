<?php

declare(strict_types=1);

namespace App\Services\PlayerStats;

/**
 * Liest eine Minecraft-Statistikdatei (world/stats/<uuid>.json) und zieht die
 * Werte heraus, die als Rangliste taugen.
 *
 * Die Datei zählt seit dem ersten Betreten der Welt, also auch aus der Zeit,
 * für die keine Logs mehr da sind.
 */
final class StatsFileParser
{
    /** Strecken zu Fuß, in Zentimetern. */
    private const ON_FOOT = [
        'minecraft:walk_one_cm',
        'minecraft:sprint_one_cm',
        'minecraft:crouch_one_cm',
        'minecraft:walk_on_water_one_cm',
        'minecraft:walk_under_water_one_cm',
        'minecraft:climb_one_cm',
    ];

    /** @return array<string, int>|null null, wenn die Datei nicht lesbar ist */
    public function parse(string $json): ?array
    {
        $data = json_decode($json, true);
        if (! is_array($data) || ! is_array($data['stats'] ?? null)) {
            return null;
        }

        $stats = $data['stats'];
        $custom = $stats['minecraft:custom'] ?? [];
        $get = fn (string $key): int => (int) ($custom[$key] ?? 0);

        $onFoot = 0;
        foreach (self::ON_FOOT as $key) {
            $onFoot += $get($key);
        }

        return [
            // Ticks, 20 je Sekunde.
            'play_time_seconds' => intdiv($get('minecraft:play_time'), 20),
            'on_foot_cm' => $onFoot,
            'fly_cm' => $get('minecraft:fly_one_cm'),
            'aviate_cm' => $get('minecraft:aviate_one_cm'),
            'boat_cm' => $get('minecraft:boat_one_cm'),
            'jumps' => $get('minecraft:jump'),
            'deaths' => $get('minecraft:deaths'),
            'mined' => $this->sum($stats['minecraft:mined'] ?? []),
            'used' => $this->sum($stats['minecraft:used'] ?? []),
            'crafted' => $this->sum($stats['minecraft:crafted'] ?? []),
        ];
    }

    /** @param  array<string, mixed>  $values */
    private function sum(array $values): int
    {
        return (int) array_sum(array_map('intval', $values));
    }
}
