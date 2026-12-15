<?php

namespace App\Providers;

use App\Services\PlayerStats\Files\PterodactylServerFiles;
use App\Services\PlayerStats\Files\ServerFiles;
use App\Services\PlayerStats\LogParser;
use App\Services\PlayerStats\StatsImporter;
use App\Services\PlayerStats\StatsReport;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Spielerstatistik: Dateien kommen im Betrieb über das Pterodactyl-Panel.
        $this->app->bind(ServerFiles::class, fn ($app) => new PterodactylServerFiles(
            $app->make(Http::class),
            (string) config('stats.pterodactyl.url'),
            (string) config('stats.pterodactyl.api_key'),
            (string) config('stats.pterodactyl.server_id'),
            (int) config('stats.pterodactyl.timeout'),
        ));

        $this->app->bind(StatsImporter::class, fn ($app) => new StatsImporter(
            $app->make(ServerFiles::class),
            DB::connection(),
            new LogParser((string) config('stats.log_timezone')),
            (string) config('stats.logs_directory'),
            (string) config('stats.world_directory'),
            (string) config('stats.usercache_file'),
            (string) config('stats.mod_directory'),
        ));

        $this->app->bind(StatsReport::class, fn () => new StatsReport(
            DB::connection(),
            (int) config('stats.cache_minutes'),
            (int) config('stats.range_days'),
            (string) config('stats.display_timezone'),
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
