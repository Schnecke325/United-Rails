<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 * Geplante Aufgaben. In Plesk läuft dafür nur ein Cronjob jede Minute:
 *   php artisan schedule:run
 */

// Spielerstatistik nur, wenn der Zugang zum Panel eingerichtet ist.
Schedule::command('stats:import')
    ->everyFifteenMinutes()
    ->withoutOverlapping(30)
    ->when(fn () => config('stats.pterodactyl.api_key') !== '' && config('stats.pterodactyl.server_id') !== '');
