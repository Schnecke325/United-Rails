<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\RequireStatsAccess;
use App\Services\PlayerStats\Files\PterodactylServerFiles;
use App\Services\PlayerStats\StatsReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakeServer as S;
use Tests\TestCase;

final class PlayerStatsTest extends TestCase
{
    use RefreshDatabase;

    private S $server;

    protected function setUp(): void
    {
        parent::setUp();
        $this->server = new S;

        $this->server->log('2026-12-01-1.log.gz', [
            S::start('01Dec2026 18:00:00.000'),
            S::join('01Dec2026 18:00:00.000', 'Alex_1', S::ALEX, 'SB'),
            S::join('01Dec2026 18:30:00.000', 'Bea', S::BEA),
            S::leave('01Dec2026 19:00:00.000', 'Bea'),
            S::stop('01Dec2026 20:00:00.000'),
        ]);
        $this->server->log('latest.log', [
            S::start('02Dec2026 10:00:00.000'),
            S::join('02Dec2026 10:05:00.000', 'Bea', S::BEA),
        ]);
        $this->server->stats(S::ALEX, 20 * 3600 * 5, 123456);
        $this->server->stats(S::CARL, 20 * 3600, 100);
        $this->server->usercache([S::CARL => 'Carl_alt']);
    }

    protected function tearDown(): void
    {
        $this->server->cleanup();
        parent::tearDown();
    }

    private function import(): void
    {
        $this->artisan('stats:import', ['--from' => $this->server->root])->assertSuccessful();
    }

    public function test_import_builds_sessions_players_and_stats(): void
    {
        $this->import();

        $this->assertSame(2, DB::table('imported_logs')->count());
        $this->assertSame(3, DB::table('play_sessions')->count());
        $this->assertSame(1, DB::table('play_sessions')->whereNull('ended_at')->count());
        $this->assertSame('stop', DB::table('play_sessions')->where('player_uuid', S::ALEX)->value('end_reason'));
        $this->assertSame(['Alex_1', 'Bea', 'Carl_alt'], DB::table('players')->orderBy('name')->pluck('name')->all());
        $this->assertSame(5 * 3600, (int) DB::table('player_stats')->where(['player_uuid' => S::ALEX, 'key' => 'play_time_seconds'])->value('value'));
        $this->assertSame(2, DB::table('server_runs')->count());
        // Keine IP-Adressen in der Datenbank.
        $this->assertSame(0, DB::table('log_events')->where('name', 'like', '%192.0.2%')->count());
    }

    public function test_rerun_and_archived_latest_log_do_not_duplicate(): void
    {
        $this->import();
        DB::table('play_sessions')->where('player_uuid', S::ALEX)->update(['afk_seconds' => 42]);

        // latest.log wird archiviert und um ein Verlassen ergänzt, eine neue latest.log beginnt.
        $this->server->remove('logs/latest.log');
        $this->server->log('2026-12-02-1.log.gz', [
            S::start('02Dec2026 10:00:00.000'),
            S::join('02Dec2026 10:05:00.000', 'Bea', S::BEA),
            S::leave('02Dec2026 11:05:00.000', 'Bea'),
        ]);
        $this->server->log('latest.log', [S::line('03Dec2026 00:00:01.000', 'Server thread/INFO', 'x/', 'tick')]);
        $this->import();
        $this->import();

        $this->assertSame(3, DB::table('imported_logs')->count());
        $this->assertSame(3, DB::table('play_sessions')->count());
        $this->assertSame(0, DB::table('play_sessions')->whereNull('ended_at')->count());
        $this->assertSame(3600, (int) DB::table('play_sessions')->where('player_uuid', S::BEA)->max('duration'));
        // Zusatzdaten einer späteren Mod bleiben beim Neuberechnen stehen.
        $this->assertSame(42, (int) DB::table('play_sessions')->where('player_uuid', S::ALEX)->value('afk_seconds'));
    }

    public function test_mod_data_fills_afk_and_totals(): void
    {
        $this->server->modSessions('2026-12-01', [
            S::modSession(S::ALEX, 'Alex_1', '2026-12-01T18:00:01Z', '2026-12-01T20:00:00Z', 5400, 1800, 600, 900, 'stop'),
            '{"kaputt',
        ]);
        $this->server->modOnline([
            S::modSession(S::BEA, 'Bea', '2026-12-02T10:05:00Z', '2026-12-02T10:30:00Z', 1440, 60),
        ]);
        $this->import();
        $this->import();

        $this->assertSame(2, DB::table('mod_sessions')->count());
        $this->assertSame(1800, (int) DB::table('play_sessions')->where('player_uuid', S::ALEX)->value('afk_seconds'));
        $this->assertSame(60, (int) DB::table('play_sessions')->where('player_uuid', S::BEA)->whereNull('ended_at')->value('afk_seconds'));
        $this->assertNull(DB::table('play_sessions')->where('player_uuid', S::BEA)->whereNotNull('ended_at')->value('afk_seconds'));
        $this->assertSame(900, (int) DB::table('player_stats')->where(['player_uuid' => S::ALEX, 'source' => 'mod', 'key' => 'ride_afk_seconds'])->value('value'));

        // Bea meldet sich ab: fertige Zeile kommt dazu, online.json ist leer.
        $this->server->modSessions('2026-12-02', [
            S::modSession(S::BEA, 'Bea', '2026-12-02T10:05:00Z', '2026-12-02T11:05:00Z', 3000, 600),
        ]);
        $this->server->modOnline([]);
        $this->import();

        $this->assertSame(0, DB::table('mod_sessions')->where('end_reason', 'open')->count());
        $this->assertSame(600, (int) DB::table('mod_sessions')->where('player_uuid', S::BEA)->value('afk_seconds'));

        $mod = app(StatsReport::class)->build()['mod'];
        $this->assertSame(1800 + 600, $mod['total']['afk_seconds']);
        $this->assertSame('Alex_1', $mod['players'][0]['name']);

        // Tabelle mit Schnitt-Zeile: aktiv (5400 + 3000) / 2, AFK (1800 + 600) / 2.
        config(['stats.access_code' => 'x']);
        $this->withSession([RequireStatsAccess::SESSION_KEY => RequireStatsAccess::fingerprint('x')])
            ->get('/admin/statistiken')
            ->assertOk()
            ->assertSeeInOrder(['Schnitt je Spieler (2)', '1 h 10 min', '0 h 20 min', '22 %']);
    }

    public function test_import_without_mod_folder_still_works(): void
    {
        $this->import();

        $this->assertSame(0, DB::table('mod_sessions')->count());
        $this->assertNull(app(StatsReport::class)->build()['mod']);
    }

    public function test_hide_command_removes_name_from_rankings(): void
    {
        $this->import();
        $this->artisan('stats:hide', ['player' => 'bea'])->assertSuccessful();

        $report = app(StatsReport::class)->build();

        $this->assertNotContains('Bea', array_column($report['playtime']['total'], 'name'));
        $this->assertSame(2, $report['peak']['count']);
    }

    public function test_pterodactyl_client_lists_and_reads_files(): void
    {
        Http::fake([
            'panel.test/api/client/servers/abc/files/list*' => Http::response(['data' => [
                ['attributes' => ['name' => 'latest.log', 'size' => 10, 'is_file' => true, 'is_symlink' => false, 'modified_at' => '2026-12-14T13:50:59+00:00']],
                ['attributes' => ['name' => 'old', 'size' => 0, 'is_file' => false, 'is_symlink' => false, 'modified_at' => null]],
            ]]),
            'panel.test/api/client/servers/abc/files/contents*' => Http::response('hallo'),
            'panel.test/api/client/servers/abc/files/download*' => Http::response(['attributes' => ['url' => 'https://node.test/dl?token=x']]),
            'node.test/*' => Http::response('gz-bytes'),
        ]);

        $files = new PterodactylServerFiles(app(Factory::class), 'https://panel.test', 'ptlc_test', 'abc');

        $list = $files->list('/logs');
        $this->assertCount(1, $list);
        $this->assertSame('latest.log', $list[0]->name);
        $this->assertSame('hallo', $files->read('/logs/latest.log'));
        $this->assertSame('gz-bytes', $files->read('/logs/2026-12-01-1.log.gz'));
        Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'Bearer ptlc_test') && $r->hasHeader('Accept', 'Application/vnd.pterodactyl.v1+json') || str_contains($r->url(), 'node.test'));
    }

    public function test_page_is_hidden_without_access_code(): void
    {
        config(['stats.access_code' => '']);
        $this->get('/admin/statistiken')->assertNotFound();
        $this->get('/admin/statistiken/zugang')->assertNotFound();
    }

    public function test_page_requires_code_and_shows_report(): void
    {
        config(['stats.access_code' => 'geheim-123']);
        $this->import();

        $this->get('/admin/statistiken')->assertRedirect('/admin/statistiken/zugang');
        $this->get('/admin/statistiken/zugang')->assertOk()->assertSee('Zugangscode');

        $this->post('/admin/statistiken/zugang', ['code' => 'falsch'])->assertSessionHasErrors('code');

        $this->post('/admin/statistiken/zugang', ['code' => 'geheim-123'])->assertRedirect('/admin/statistiken');
        $this->get('/admin/statistiken')
            ->assertOk()
            ->assertSee('Spielerstatistik')
            ->assertSee('stats-data', false)
            ->assertSee('noindex', false)
            ->assertSee('Noch keine Daten von der Server-Mod');

        // Ein neuer Code sperrt bestehende Sitzungen aus.
        config(['stats.access_code' => 'neu-456']);
        $this->get('/admin/statistiken')->assertRedirect('/admin/statistiken/zugang');
    }

    public function test_page_without_data_shows_placeholder(): void
    {
        config(['stats.access_code' => 'x']);
        $this->withSession([RequireStatsAccess::SESSION_KEY => RequireStatsAccess::fingerprint('x')])
            ->get('/admin/statistiken')
            ->assertOk()
            ->assertSee('Noch keine Daten');
    }
}
