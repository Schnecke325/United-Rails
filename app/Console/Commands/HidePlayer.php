<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\PlayerStats\StatsReport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Blendet einen Spieler auf Wunsch aus der Statistik aus, oder wieder ein.
 * Er zählt dann in Summen und Schnitten mit, erscheint aber nirgends mit Namen.
 */
final class HidePlayer extends Command
{
    protected $signature = 'stats:hide {player : Name oder UUID} {--undo : Wieder einblenden}';

    protected $description = 'Spielerstatistik: Spieler aus- oder wieder einblenden';

    public function handle(): int
    {
        $player = (string) $this->argument('player');
        $rows = DB::table('players')
            ->where('uuid', strtolower($player))
            ->orWhereRaw('lower(name) = ?', [strtolower($player)])
            ->get();

        if ($rows->count() !== 1) {
            $this->error($rows->isEmpty() ? 'Spieler nicht gefunden.' : 'Name nicht eindeutig, bitte die UUID angeben.');

            return self::FAILURE;
        }

        $hidden = ! $this->option('undo');
        DB::table('players')->where('uuid', $rows[0]->uuid)->update(['hidden' => $hidden, 'updated_at' => now()]);
        Cache::forget(StatsReport::CACHE_KEY);

        $this->info(($rows[0]->name ?? $rows[0]->uuid).($hidden ? ' ist ausgeblendet.' : ' ist wieder sichtbar.'));

        return self::SUCCESS;
    }
}
