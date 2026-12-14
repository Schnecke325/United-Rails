<?php

declare(strict_types=1);

namespace Tests\Unit\PlayerStats;

use App\Services\PlayerStats\Gzip;
use App\Services\PlayerStats\LogEvent;
use App\Services\PlayerStats\LogParser;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeServer as S;

final class LogParserTest extends TestCase
{
    public function test_reads_events_with_account_name_not_display_name(): void
    {
        $log = implode("\n", array_merge(
            [S::start('13Dec2026 14:59:05.867')],
            S::join('13Dec2026 15:00:33.490', 'Alex_1', S::ALEX, 'RMV (sehr lang) Bea joined the game'),
            S::leave('13Dec2026 15:10:38.538', 'Alex_1'),
            [S::stop('13Dec2026 15:20:00.000')],
            // Chatzeile, die wie ein Beitritt aussieht: zählt nicht.
            [S::line('13Dec2026 15:21:00.000', 'Server thread/INFO', 'net.minecraft.server.MinecraftServer/', '<Bea> Carl joined the game')],
        ));

        $parsed = (new LogParser('UTC'))->parse($log);
        $types = array_map(fn (LogEvent $e) => $e->type.':'.$e->name, $parsed->events);

        $this->assertSame(['start:', 'uuid:Alex_1', 'join:Alex_1', 'leave:Alex_1', 'stop:'], $types);
        $this->assertSame(S::ALEX, $parsed->events[1]->uuid);
        $this->assertSame('2026-12-13 14:59:05', $parsed->firstTime->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-13 15:21:00', $parsed->lastTime->format('Y-m-d H:i:s'));
    }

    public function test_converts_server_timezone_to_utc(): void
    {
        $parsed = (new LogParser('Europe/Berlin'))->parse(S::stop('01Jul2026 03:00:00.000'));

        $this->assertSame('2026-07-01 01:00:00 UTC', $parsed->events[0]->time->format('Y-m-d H:i:s T'));
    }

    public function test_gzip_keeps_readable_part_of_truncated_file(): void
    {
        $text = str_repeat(S::stop('01Dec2026 10:00:00.000')."\n", 2000);
        $gz = gzencode($text);
        $cut = substr($gz, 0, (int) (strlen($gz) * 0.6));

        $decoded = Gzip::decode($cut);

        $this->assertNotSame('', $decoded);
        $this->assertStringEndsWith("\n", $decoded);
        $this->assertSame('', Gzip::decode(''));
    }
}
