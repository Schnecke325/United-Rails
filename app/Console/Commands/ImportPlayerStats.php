<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\PlayerStats\Files\LocalServerFiles;
use App\Services\PlayerStats\Files\ServerFiles;
use App\Services\PlayerStats\StatsImporter;
use Illuminate\Console\Command;
use Throwable;

/**
 * Holt Logs und Statistikdateien vom Minecraft-Server.
 *
 * Läuft über den Scheduler alle 15 Minuten. Mit --from liest er stattdessen
 * aus einem lokalen Ordner, der aufgebaut ist wie der Serverordner (logs/,
 * cur-s7/stats/, usercache.json). Das ist für den ersten Import von Hand.
 */
final class ImportPlayerStats extends Command
{
    protected $signature = 'stats:import {--from= : Lokaler Ordner statt Pterodactyl-API}';

    protected $description = 'Spielerstatistik: Logs und Statistikdateien vom Minecraft-Server importieren';

    public function handle(): int
    {
        $from = $this->option('from');
        if (is_string($from) && $from !== '') {
            if (! is_dir($from)) {
                $this->error("Ordner nicht gefunden: {$from}");

                return self::FAILURE;
            }
            $this->laravel->instance(ServerFiles::class, new LocalServerFiles($from));
        }

        try {
            $messages = $this->laravel->make(StatsImporter::class)->run();
        } catch (Throwable $e) {
            $this->error('Import fehlgeschlagen: '.$e->getMessage());
            report($e);

            return self::FAILURE;
        }

        foreach ($messages as $message) {
            $this->line($message);
        }

        return self::SUCCESS;
    }
}
