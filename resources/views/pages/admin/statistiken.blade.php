@extends('layouts.public')

@section('title', 'Spielerstatistik')
@section('robots', 'noindex, nofollow')

@push('scripts')
    @vite('resources/js/stats.js')
@endpush

@section('content')
    <x-layout.page-header
        eyebrow="Intern"
        title="Spielerstatistik"
        description="Ausgewertet aus den Server-Logs und den Statistikdateien der Welt. Alle Zeiten in deutscher Zeit."
    >
        @if ($report)
            <p class="text-sm text-fg-muted">
                Zeitraum <span data-stat="range"></span>. Stand {{ \Illuminate\Support\Carbon::parse($report['meta']['updated_at'])->format('d.m.Y, H:i') }} Uhr,
                wird alle 15 Minuten aktualisiert.
            </p>
        @endif
    </x-layout.page-header>

    @if (! $report)
        <x-ui.section tone="base">
            <x-ui.placeholder title="Noch keine Daten" token="php artisan stats:import">
                Es wurde noch nichts importiert. Der Import läuft alle 15 Minuten, sobald
                PTERODACTYL_URL, PTERODACTYL_API_KEY und PTERODACTYL_SERVER_ID gesetzt sind.
            </x-ui.placeholder>
        </x-ui.section>
    @else
        <script type="application/json" id="stats-data">@json($report)</script>

        <div class="border-b border-[var(--border-subtle)] bg-[var(--surface-0)]">
            <div class="ur-container py-6">
                <div class="st-kpis" data-stat="kpis"></div>
                <p class="mt-3 text-sm text-fg-muted">
                    Wer im Spiel AFK steht, zählt hier als online. Die Logs sagen nur, wann jemand auf dem Server ist, nicht ob er spielt. Wie viel davon AFK war, misst die Server-Mod, siehe <a href="#afk" class="underline">Aktiv und AFK</a>.
                </p>
            </div>
        </div>

        <nav class="st-jump" aria-label="Abschnitte">
            <div class="ur-container">
                <a href="#zeiten">Wann gespielt wird</a>
                <a href="#zahlen">Spielerzahlen</a>
                <a href="#ranglisten">Ranglisten</a>
                <a href="#afk">Aktiv und AFK</a>
                <a href="#laufzeit">Server-Laufzeit</a>
                <a href="#statistikdateien">Statistikdateien</a>
            </div>
        </nav>

        <x-ui.section tone="base" id="zeiten">
            <x-ui.section-heading title="Wann gespielt wird" description="Durchschnittlich gleichzeitig online, über alle Tage im Zeitraum. Zeiten ohne laufenden Server zählen als null." />
            <div class="st-grid mt-8">
                <x-ui.card class="p-5">
                    <h3 class="st-h3">Tagesverlauf</h3>
                    <div class="st-chart"><canvas data-stat="curve" aria-label="Durchschnittlich online je Uhrzeit" role="img"></canvas></div>
                </x-ui.card>
                <x-ui.card class="p-5">
                    <h3 class="st-h3">Wochentag und Uhrzeit</h3>
                    <div class="st-heat" data-stat="heat"></div>
                    <div class="st-legend"><span>0</span><span class="st-ramp"></span><span data-stat="heatmax"></span><span>Spieler im Schnitt</span></div>
                </x-ui.card>
            </div>
        </x-ui.section>

        <x-ui.section tone="raised" id="zahlen">
            <x-ui.section-heading title="Spielerzahlen" description="Je Tag der Schnitt gleichzeitig online und wie viele verschiedene Spieler da waren." />
            <div class="st-grid mt-8">
                <x-ui.card class="p-5">
                    <h3 class="st-h3">Ø gleichzeitig online je Tag</h3>
                    <div class="st-chart"><canvas data-stat="dayavg" role="img" aria-label="Durchschnittlich online je Tag"></canvas></div>
                </x-ui.card>
                <x-ui.card class="p-5">
                    <h3 class="st-h3">Verschiedene Spieler je Tag</h3>
                    <div class="st-chart"><canvas data-stat="daydist" role="img" aria-label="Verschiedene Spieler je Tag"></canvas></div>
                </x-ui.card>
            </div>
            <x-ui.card class="mt-6 p-5">
                <h3 class="st-h3">Wochen</h3>
                <table class="st-table st-stack">
                    <thead><tr><th>Woche</th><th class="num">Ø online</th><th class="num">Verschiedene Spieler</th><th>Stärkste Uhrzeit</th><th>Zum ersten Mal im Log</th></tr></thead>
                    <tbody data-stat="weeks"></tbody>
                </table>
                <p class="mt-3 text-sm text-fg-muted"><span data-stat="months"></span> „Zum ersten Mal im Log“ heißt nicht neu auf dem Server, wenn die Logs erst später beginnen.</p>
            </x-ui.card>
        </x-ui.section>

        <x-ui.section tone="base" id="ranglisten">
            <x-ui.section-heading title="Ranglisten" description="Spielzeit laut Logs, also mit AFK-Zeit." />
            <div class="st-grid mt-8">
                <x-ui.card class="p-5">
                    <h3 class="st-h3">Meiste Spielzeit</h3>
                    <div class="st-tabs" data-stat="ptabs" role="group" aria-label="Zeitraum"></div>
                    <div class="st-bars" data-stat="playtime"></div>
                </x-ui.card>
                <x-ui.card class="p-5">
                    <h3 class="st-h3">Aktivste Spieler, Tage mit Login</h3>
                    <div class="st-bars" data-stat="active"></div>
                </x-ui.card>
            </div>
            <div class="st-grid mt-6">
                <x-ui.card class="p-5">
                    <h3 class="st-h3">Längste einzelne Sitzungen</h3>
                    <table class="st-table st-stack">
                        <thead><tr><th>Spieler</th><th>Beginn</th><th class="num">Dauer</th><th>Ende durch</th></tr></thead>
                        <tbody data-stat="longest"></tbody>
                    </table>
                </x-ui.card>
                <x-ui.card class="p-5">
                    <h3 class="st-h3">Wer war an welchem Tag am längsten online</h3>
                    <div class="st-scroll">
                        <table class="st-table st-stack">
                            <thead><tr><th>Tag</th><th>Spieler</th><th class="num">Zeit</th></tr></thead>
                            <tbody data-stat="perday"></tbody>
                        </table>
                    </div>
                </x-ui.card>
            </div>
        </x-ui.section>

        @php
            $mod = $report['mod'] ?? null;
            // Wie hm() in stats.js, damit alle Tabellen gleich aussehen.
            $hours = fn (int $s): string => intdiv($s, 3600).' h '.str_pad((string) intdiv($s % 3600, 60), 2, '0', STR_PAD_LEFT).' min';
            $kpi = fn (int $s): string => $s >= 3600 ? number_format($s / 3600, 1, ',', '.').' h' : intdiv($s, 60).' min';
            $share = fn (int $part, int $all): string => $all > 0 ? round(100 * $part / $all).' %' : '–';
        @endphp
        <x-ui.section tone="raised" id="afk">
            <x-ui.section-heading title="Aktiv und AFK" description="Von der Server-Mod gemessen. AFK heißt: länger als ein paar Minuten keine Bewegung, kein Umsehen, keine Aktion. Die ganze Pause zählt dann als AFK. Mitgefahren heißt: sitzend in Zug, Lore oder auf einem Tier." />
            @if ($mod === null)
                <x-ui.placeholder title="Noch keine Daten von der Server-Mod" token="unitedrails-stats">
                    Sobald die Mod auf dem Minecraft-Server läuft, erscheinen hier aktive Zeit, AFK-Zeit und Mitfahrzeit je Spieler.
                </x-ui.placeholder>
            @else
                @php
                    $t = $mod['total'];
                    $all = $t['active_seconds'] + $t['afk_seconds'];
                @endphp
                <div class="st-kpis st-kpis-light mt-8">
                    <div><b>{{ $kpi($t['active_seconds']) }}</b><span>aktiv</span></div>
                    <div><b>{{ $kpi($t['afk_seconds']) }}</b><span>AFK</span></div>
                    <div><b>{{ $share($t['afk_seconds'], $all) }}</b><span>der Zeit AFK</span></div>
                    <div><b>{{ $kpi($t['ride_active_seconds'] + $t['ride_afk_seconds']) }}</b><span>mitgefahren</span></div>
                </div>
                <x-ui.card class="mt-6 p-5">
                    <h3 class="st-h3">Je Spieler</h3>
                    <div class="st-scroll">
                        <table class="st-table st-stack">
                            <thead><tr><th>Spieler</th><th class="num">Aktiv</th><th class="num">AFK</th><th class="num">AFK-Anteil</th><th class="num">Mitgefahren aktiv</th><th class="num">Mitgefahren AFK</th></tr></thead>
                            <tbody>
                                @foreach ($mod['players'] as $p)
                                    <tr>
                                        <td>{{ $p['name'] !== '' ? $p['name'] : 'Unbekannt' }}</td>
                                        <td class="num">{{ $hours($p['active_seconds']) }}</td>
                                        <td class="num">{{ $hours($p['afk_seconds']) }}</td>
                                        <td class="num">{{ $share($p['afk_seconds'], $p['active_seconds'] + $p['afk_seconds']) }}</td>
                                        <td class="num">{{ $hours($p['ride_active_seconds']) }}</td>
                                        <td class="num">{{ $hours($p['ride_afk_seconds']) }}</td>
                                    </tr>
                                @endforeach
                                @php
                                    $n = max(count($mod['players']), 1);
                                    $avg = fn (string $k): int => intdiv(array_sum(array_column($mod['players'], $k)), $n);
                                @endphp
                                @if (count($mod['players']) > 1)
                                    <tr class="st-avg-row">
                                        <td>Schnitt je Spieler ({{ count($mod['players']) }})</td>
                                        <td class="num">{{ $hours($avg('active_seconds')) }}</td>
                                        <td class="num">{{ $hours($avg('afk_seconds')) }}</td>
                                        <td class="num">{{ $share($avg('afk_seconds'), $avg('active_seconds') + $avg('afk_seconds')) }}</td>
                                        <td class="num">{{ $hours($avg('ride_active_seconds')) }}</td>
                                        <td class="num">{{ $hours($avg('ride_afk_seconds')) }}</td>
                                    </tr>
                                @endif
                            </tbody>
                        </table>
                    </div>
                    <p class="mt-3 text-sm text-fg-muted">Die Mod misst seit {{ $mod['since'] }}. Ältere Sitzungen haben keine AFK-Werte.</p>
                </x-ui.card>
            @endif
        </x-ui.section>

        <x-ui.section tone="base" id="laufzeit">
            <x-ui.section-heading title="Server-Laufzeit" description="Aus den Start- und Stopp-Zeilen der Logs. Fehlt vor einem Neustart die Stopp-Zeile oder fehlt eine Logdatei, ist unklar, ob der Server lief. Diese Zeit zählt nicht in die Prozentangabe." />
            <div class="st-kpis st-kpis-light mt-8" data-stat="ukpis"></div>
            <x-ui.card class="mt-6 p-5">
                <h3 class="st-h3">Je Tag</h3>
                <div class="st-chart"><canvas data-stat="udays" role="img" aria-label="Laufzeit je Tag"></canvas></div>
            </x-ui.card>
            <x-ui.card class="mt-6 p-5">
                <h3 class="st-h3">Ausfälle über 10 Minuten</h3>
                <div class="st-scroll">
                    <table class="st-table st-stack">
                        <thead><tr><th>Von</th><th>Bis</th><th class="num">Dauer</th><th>Art</th></tr></thead>
                        <tbody data-stat="downs"></tbody>
                    </table>
                </div>
            </x-ui.card>
        </x-ui.section>

        <x-ui.section tone="raised" id="statistikdateien">
            <x-ui.section-heading title="Aus den Statistikdateien" description="Minecraft zählt diese Werte selbst, seit der Spieler die Welt zum ersten Mal betreten hat. Sie reichen also weiter zurück als die Logs." />
            <div class="st-tabs mt-8" data-stat="stabs" role="group" aria-label="Wert"></div>
            <x-ui.card class="p-5"><div class="st-bars" data-stat="statbars"></div></x-ui.card>
        </x-ui.section>

        <div class="st-tip" data-stat="tip" hidden></div>
    @endif
@endsection
