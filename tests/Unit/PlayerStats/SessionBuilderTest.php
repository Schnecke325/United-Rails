<?php

declare(strict_types=1);

namespace Tests\Unit\PlayerStats;

use App\Services\PlayerStats\LogParser;
use App\Services\PlayerStats\PlaySession;
use App\Services\PlayerStats\SessionBuilder;
use App\Services\PlayerStats\StatsCalculator;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeServer as S;

final class SessionBuilderTest extends TestCase
{
    /** @param  list<list<string|list<string>>>  $files */
    private function build(array $files): SessionBuilder
    {
        $parser = new LogParser('UTC');
        $builder = new SessionBuilder;
        foreach ($files as $lines) {
            $builder->add($parser->parse(implode("\n", array_merge(...array_map(fn ($l) => (array) $l, $lines)))));
        }

        return $builder;
    }

    public function test_session_runs_across_midnight_log_rollover(): void
    {
        $b = $this->build([
            [S::start('01Dec2026 20:00:00.000'), S::join('01Dec2026 23:00:00.000', 'Alex_1', S::ALEX)],
            [S::line('02Dec2026 00:05:00.000', 'Server thread/INFO', 'x/', 'tick'), S::leave('02Dec2026 01:00:00.000', 'Alex_1')],
        ]);

        [$s] = $b->sessions();
        $this->assertSame(7200, $s->seconds());
        $this->assertSame(PlaySession::END_LEFT, $s->endReason);
        $this->assertCount(1, $b->runs());
    }

    public function test_missing_leave_ends_at_stop_or_at_last_line_before_restart(): void
    {
        $b = $this->build([
            [S::start('01Dec2026 10:00:00.000'), S::join('01Dec2026 10:00:00.000', 'Alex_1', S::ALEX), S::stop('01Dec2026 11:00:00.000')],
            [S::start('01Dec2026 12:00:00.000'), S::join('01Dec2026 12:00:00.000', 'Bea', S::BEA), S::line('01Dec2026 12:30:00.000', 'Server thread/INFO', 'x/', 'tick')],
            [S::start('01Dec2026 13:00:00.000'), S::join('01Dec2026 13:10:00.000', 'Carl', S::CARL)],
        ]);

        [$a, $bea, $carl] = $b->sessions();
        $this->assertSame([3600, PlaySession::END_STOP], [$a->seconds(), $a->endReason]);
        $this->assertSame([1800, PlaySession::END_CRASH], [$bea->seconds(), $bea->endReason]);
        $this->assertTrue($carl->isOpen());

        $runs = $b->runs();
        $this->assertSame(['stop', 'crash', null], array_column($runs, 'end_reason'));
    }

    public function test_calculator_counts_peak_and_hides_players(): void
    {
        $b = $this->build([[
            S::start('01Dec2026 18:00:00.000'),
            S::join('01Dec2026 18:00:00.000', 'Alex_1', S::ALEX),
            S::join('01Dec2026 18:30:00.000', 'Bea', S::BEA),
            S::leave('01Dec2026 19:00:00.000', 'Bea'),
            S::leave('01Dec2026 20:00:00.000', 'Alex_1'),
            S::stop('01Dec2026 20:00:00.000'),
        ]]);

        $sessions = $b->sessions();
        $report = (new StatsCalculator($sessions, $b->names(), $sessions[0]->start, new \DateTimeImmutable('2026-12-01 21:00:00 UTC')))
            ->withHidden([S::BEA])
            ->withRuns($b->runs())
            ->report();

        $this->assertSame(2, $report['peak']['count']);
        $this->assertSame('2026-12-01 19:30', $report['peak']['at']);
        $this->assertSame(['Alex_1'], $report['peak']['players']);
        $this->assertSame(['Alex_1'], array_column($report['playtime']['total'], 'name'));
        $this->assertSame(7200, $report['playtime']['total'][0]['seconds']);
        $this->assertSame(2, $report['distinct_players']['day']['2026-12-01']);
        // 19 Uhr deutscher Zeit ist 18 Uhr UTC: Alex 60 min, Bea 30 min.
        $this->assertEqualsWithDelta(1.5, $report['heatmap'][2][19], 0.01);
        $this->assertSame(100.0, (float) $report['uptime']['percent']);
    }
}
