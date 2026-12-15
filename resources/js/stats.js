/**
 * Statistikseite: zeichnet Diagramme und Listen aus den Daten, die der Server
 * als JSON in die Seite legt. Liniendiagramme und Säulen mit Chart.js, die
 * Heatmap und die Balkenlisten als schlichtes HTML.
 */

import {
    BarController,
    BarElement,
    CategoryScale,
    Chart,
    Filler,
    Legend,
    LinearScale,
    LineController,
    LineElement,
    PointElement,
    Tooltip,
} from 'chart.js';

Chart.register(LineController, LineElement, PointElement, BarController, BarElement, CategoryScale, LinearScale, Filler, Legend, Tooltip);

/**
 * Schnitt als gestrichelte Linie quer über das Diagramm, mit Beschriftung am
 * rechten Rand. Einstellung je Diagramm: plugins.avgLine = { value, label, color }.
 */
const mean = (values) => (values.length ? values.reduce((a, b) => a + b, 0) / values.length : 0);
Chart.register({
    id: 'avgLine',
    afterDatasetsDraw(chart, _args, opts) {
        if (!opts || typeof opts.value !== 'number' || !Number.isFinite(opts.value)) return;
        const { ctx, chartArea: area, scales } = chart;
        const y = scales.y.getPixelForValue(opts.value);
        if (y < area.top || y > area.bottom) return;
        ctx.save();
        ctx.strokeStyle = opts.color;
        ctx.lineWidth = 1.5;
        ctx.setLineDash([6, 4]);
        ctx.beginPath();
        ctx.moveTo(area.left, y);
        ctx.lineTo(area.right, y);
        ctx.stroke();
        ctx.setLineDash([]);
        ctx.font = '600 12px ' + (Chart.defaults.font.family || 'sans-serif');
        const w = ctx.measureText(opts.label).width;
        const x = area.right - w - 8;
        const ty = y - 6 < area.top + 12 ? y + 16 : y - 6;
        ctx.fillStyle = opts.background;
        ctx.fillRect(x - 4, ty - 12, w + 8, 16);
        ctx.fillStyle = opts.color;
        ctx.fillText(opts.label, x, ty);
        ctx.restore();
    },
});

const source = document.getElementById('stats-data');

if (source) {
    const R = JSON.parse(source.textContent);
    const css = getComputedStyle(document.documentElement);
    const token = (name) => css.getPropertyValue(name).trim();
    const C = {
        accent: token('--accent'),
        accentSoft: token('--accent-soft'),
        ink: token('--fg-primary'),
        muted: token('--fg-muted'),
        line: token('--border-subtle'),
        clear: token('--signal-clear'),
        stop: token('--signal-stop'),
        unknown: token('--border-default'),
        dark: token('--surface-dark'),
    };

    const $ = (name) => document.querySelector(`[data-stat="${name}"]`);
    const esc = (s) => String(s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
    const nf = (v, d = 1) => Number(v).toLocaleString('de-DE', { minimumFractionDigits: d, maximumFractionDigits: d });
    const hrs = (s) => (s >= 36000 ? nf(s / 3600, 0) : nf(s / 3600, 1)) + ' h';
    const hm = (s) => Math.floor(s / 3600) + ' h ' + String(Math.round((s % 3600) / 60)).padStart(2, '0') + ' min';
    const dh = (m) => (m >= 1440 ? nf(m / 1440, 1) + ' Tage' : m >= 60 ? nf(m / 60, 1) + ' h' : m + ' min');
    const dmy = (d) => {
        const [y, m, t] = d.slice(0, 10).split('-');
        return `${t}.${m}.` + (d.length > 10 ? ' ' + d.slice(11) : '');
    };
    const wd = ['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'];
    const wdOf = (d) => wd[(new Date(d.slice(0, 10) + 'T12:00:00Z').getUTCDay() + 6) % 7];
    const weekLabel = (w) => 'KW ' + w.slice(6);
    const monthNames = ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];
    const monthLabel = (m) => monthNames[Number(m.slice(5)) - 1] + ' ' + m.slice(0, 4);
    const reasons = { left: 'Verlassen', stop: 'Serverstopp', crash: 'Neustart ohne Stopp', rejoin: 'Neuer Login', online: 'läuft noch' };

    // Hinweisfenster, für Chart.js und für die HTML-Teile gleich.
    const tip = $('tip');
    const show = (x, y, html) => {
        tip.innerHTML = html;
        tip.hidden = false;
        tip.style.left = Math.min(x + 14, innerWidth - tip.offsetWidth - 8) + 'px';
        tip.style.top = Math.min(y + 14, innerHeight - tip.offsetHeight - 8) + 'px';
    };
    const hide = () => (tip.hidden = true);
    const who = (obj, label, n = 6) => {
        const e = Object.entries(obj || {});
        if (!e.length) return '<ul><li>niemand</li></ul>';
        const t = (m) => (m >= 60 ? nf(m / 60, 1) + ' h' : m + ' min');
        return `<ul>${e.slice(0, n).map(([k, m]) => `<li>${esc(k)}<span>${t(m)}</span></li>`).join('')}</ul>` +
            (e.length > n ? `<small>und ${e.length - n} weitere</small><br>` : '') + `<small>${label}</small>`;
    };
    const externalTooltip = (html) => (ctx) => {
        const { chart, tooltip } = ctx;
        if (tooltip.opacity === 0 || !tooltip.dataPoints?.length) return hide();
        const r = chart.canvas.getBoundingClientRect();
        show(r.left + tooltip.caretX, r.top + tooltip.caretY, html(tooltip.dataPoints[0].dataIndex));
    };

    Chart.defaults.font.family = token('--font-sans') || 'sans-serif';
    Chart.defaults.color = C.muted;
    Chart.defaults.maintainAspectRatio = false;
    if (matchMedia('(prefers-reduced-motion: reduce)').matches) Chart.defaults.animation = false;

    const axes = (yTitle) => ({
        x: { grid: { display: false }, ticks: { autoSkip: true, maxRotation: 0 } },
        y: { beginAtZero: true, grid: { color: C.line }, ticks: { precision: 0 }, title: yTitle ? { display: true, text: yTitle } : undefined },
    });

    const avgLine = (value, label) => ({ value, label: label(value), color: C.ink, background: 'rgba(255,255,255,0.85)' });

    // Kennzahlen oben
    const days = Object.keys(R.average_online.day);
    const allAvg = days.reduce((a, d) => a + R.average_online.day[d], 0) / Math.max(days.length, 1);
    $('range').textContent = dmy(R.range.from) + ' bis ' + dmy(R.range.to);
    $('kpis').innerHTML = [
        [R.peak.count, 'Spitzenwert gleichzeitig', R.peak.at ? dmy(R.peak.at) + ' Uhr' : ''],
        [nf(allAvg, 2), 'Ø gleichzeitig online', 'über den ganzen Zeitraum'],
        [R.playtime.total.length, 'verschiedene Spieler', 'in den Logs'],
        [R.meta.sessions, 'Sitzungen', 'aus ' + R.meta.files + ' Logdateien'],
        [R.online_now.length, 'gerade online', R.online_now.map(esc).join(', ') || 'niemand'],
    ].map(([v, l, s]) => `<div><b>${esc(v)}</b><span>${l}</span><small>${s}</small></div>`).join('');

    // Tagesverlauf
    new Chart($('curve'), {
        type: 'line',
        data: {
            labels: R.hour_curve.map((_, h) => h + ' Uhr'),
            datasets: [{ data: R.hour_curve, borderColor: C.accent, backgroundColor: C.accentSoft, fill: true, borderWidth: 2, pointRadius: 0, pointHoverRadius: 5, tension: 0.25 }],
        },
        options: {
            interaction: { mode: 'index', intersect: false },
            scales: axes(),
            plugins: {
                avgLine: avgLine(mean(R.hour_curve), (v) => 'Ø ' + nf(v, 2) + ' Spieler'),
                legend: { display: false },
                tooltip: {
                    enabled: false,
                    external: externalTooltip((h) => `${h}:00 bis ${h + 1}:00 Uhr<br><b>${nf(R.hour_curve[h], 2)}</b> Spieler im Schnitt` +
                        who(R.players_by.hour[h], 'Zeit in dieser Stunde, alle Tage zusammen')),
                },
            },
        },
    });

    // Heatmap
    const heat = $('heat');
    const hmax = Math.max(0.01, ...Object.values(R.heatmap).flatMap((o) => Object.values(o)));
    let hh = '<span></span>' + Array.from({ length: 24 }, (_, h) => `<span>${h % 6 === 0 ? h : ''}</span>`).join('');
    for (let d = 1; d <= 7; d++) {
        hh += `<span>${wd[d - 1]}</span>`;
        for (let h = 0; h < 24; h++) {
            const v = R.heatmap[d][h];
            hh += v === 0 ? `<i class="z" data-d="${d}" data-h="${h}"></i>` : `<i style="opacity:${(0.12 + (0.88 * v) / hmax).toFixed(2)}" data-d="${d}" data-h="${h}"></i>`;
        }
    }
    heat.innerHTML = hh;
    $('heatmax').textContent = nf(hmax, 1);
    heat.addEventListener('mousemove', (e) => {
        const c = e.target.closest('i');
        if (!c) return hide();
        const d = +c.dataset.d, h = +c.dataset.h;
        show(e.clientX, e.clientY, `${wd[d - 1]}, ${h}:00 bis ${h + 1}:00 Uhr<br><b>${nf(R.heatmap[d][h], 2)}</b> Spieler im Schnitt` +
            who(R.players_by.slot[d + '-' + h], 'Zeit in dieser Stunde, alle ' + wd[d - 1] + ' zusammen'));
    });
    heat.addEventListener('mouseleave', hide);

    // Säulen je Tag
    const dayBars = (el, data, fmt, avgFmt) => {
        const keys = Object.keys(data);
        const values = keys.map((k) => data[k]);
        new Chart(el, {
            type: 'bar',
            data: { labels: keys.map(dmy), datasets: [{ data: keys.map((k) => data[k]), backgroundColor: C.accent, hoverBackgroundColor: C.ink, borderRadius: 3, maxBarThickness: 28 }] },
            options: {
                scales: axes(),
                plugins: {
                    avgLine: avgLine(mean(values), avgFmt),
                    legend: { display: false },
                    tooltip: {
                        enabled: false,
                        external: externalTooltip((i) => `${wdOf(keys[i])}, ${dmy(keys[i])}<br><b>${fmt(data[keys[i]])}</b>` + who(R.players_by.day[keys[i]], 'Zeit an diesem Tag', 10)),
                    },
                },
            },
        });
    };
    dayBars($('dayavg'), R.average_online.day, (v) => nf(v, 2) + ' im Schnitt', (v) => 'Ø ' + nf(v, 2) + ' je Tag');
    dayBars($('daydist'), R.distinct_players.day, (v) => v + ' Spieler', (v) => 'Ø ' + nf(v, 1) + ' Spieler je Tag');

    // Wochen und Monate
    $('weeks').innerHTML = Object.keys(R.average_online.week).map((w) => {
        const t = R.top_hour_per_week[w], n = R.new_players_per_week[w] || [];
        return `<tr><td>${weekLabel(w)}</td><td class="num">${nf(R.average_online.week[w], 2)}</td><td class="num">${R.distinct_players.week[w] ?? 0}</td>` +
            `<td>${t ? t.hour + ' Uhr, Ø ' + nf(t.average, 1) : ''}</td><td>${n.map(esc).join(', ')}</td></tr>`;
    }).join('');
    $('months').textContent = Object.keys(R.average_online.month)
        .map((m) => `${monthLabel(m)}: Ø ${nf(R.average_online.month[m], 2)} online, ${R.distinct_players.month[m] ?? 0} Spieler.`).join(' ');

    // Balkenlisten
    // Balkenliste. avg: Schnitt über alle Spieler der Liste, auch die nicht
    // gezeigten; erscheint als senkrechte gestrichelte Linie in jedem Balken.
    const bars = (el, rows, fmt, avg = null, avgOf = '') => {
        const mx = Math.max(...rows.map((r) => r.v), avg ?? 0, 1);
        const mark = avg === null ? '' : `<b class="avg" style="left:${((100 * avg) / mx).toFixed(1)}%"></b>`;
        el.innerHTML = (rows.map((r) => `<div class="st-bar"><span class="n" title="${esc(r.n)}">${esc(r.n)}</span>` +
            `<span class="t"><i style="width:${((100 * r.v) / mx).toFixed(1)}%"></i>${mark}</span><span class="v">${fmt(r.v)}</span></div>`).join('') ||
            '<p class="text-sm text-fg-muted">Keine Daten.</p>') +
            (avg === null || !rows.length ? '' : `<p class="st-avg-note"><span></span>Schnitt ${esc(avgOf)}: ${fmt(avg)}</p>`);
    };
    const tabs = (el, items, onPick) => {
        el.innerHTML = items.map(([k, l]) => `<button type="button" data-k="${esc(k)}">${esc(l)}</button>`).join('');
        const pick = (k) => {
            onPick(k);
            for (const b of el.children) b.setAttribute('aria-pressed', String(b.dataset.k === k));
        };
        el.addEventListener('click', (e) => {
            const b = e.target.closest('button');
            if (b) pick(b.dataset.k);
        });
        pick(items[0][0]);
    };

    const periods = [['total', 'Gesamt']]
        .concat(Object.keys(R.playtime.month).reverse().map((m) => ['m:' + m, monthLabel(m)]))
        .concat(Object.keys(R.playtime.week).reverse().slice(0, 8).map((w) => ['w:' + w, weekLabel(w)]));
    tabs($('ptabs'), periods, (k) => {
        const list = k === 'total' ? R.playtime.total : k[0] === 'm' ? R.playtime.month[k.slice(2)] : R.playtime.week[k.slice(2)];
        const all = list || [];
        bars($('playtime'), all.slice(0, 12).map((r) => ({ n: r.name, v: r.seconds })), hrs, mean(all.map((r) => r.seconds)), `aller ${all.length} Spieler`);
    });
    bars($('active'), R.active_days.slice(0, 12).map((r) => ({ n: r.name, v: r.days })), (v) => nf(v, Number.isInteger(v) ? 0 : 1) + ' Tage',
        mean(R.active_days.map((r) => r.days)), `aller ${R.active_days.length} Spieler`);

    $('longest').innerHTML = R.longest_sessions.map((s) => `<tr><td>${esc(s.name)}</td><td>${wdOf(s.start)}, ${dmy(s.start)}</td>` +
        `<td class="num">${hm(s.seconds)}</td><td>${reasons[s.end_reason || 'online']}</td></tr>`).join('');
    $('perday').innerHTML = Object.keys(R.longest_per_day).reverse().map((d) => `<tr><td>${wdOf(d)}, ${dmy(d)}</td>` +
        `<td>${esc(R.longest_per_day[d].name)}</td><td class="num">${hm(R.longest_per_day[d].seconds)}</td></tr>`).join('');

    // Server-Laufzeit
    const U = R.uptime || {};
    if (U.days) {
        $('ukpis').innerHTML = [
            [U.percent === null ? 'k. A.' : nf(U.percent, 1) + ' %', 'Uptime', 'der Zeit, für die die Logs Klarheit geben'],
            [U.restarts, 'Neustarts mit Stopp', 'im Zeitraum'],
            [U.unclear_ends, 'Neustarts ohne Stopp', 'Absturz oder fehlende Logdatei'],
            [dh(Math.round(U.longest_run.seconds / 60)), 'längste Laufzeit am Stück', dmy(U.longest_run.start) + ' bis ' + dmy(U.longest_run.end)],
            [U.running_since ? dmy(U.running_since).slice(0, 6) : 'aus', 'läuft seit', U.running_since ? dmy(U.running_since) + ' Uhr' : ''],
        ].map(([v, l, s]) => `<div><b>${esc(v)}</b><span>${l}</span><small>${esc(s)}</small></div>`).join('');

        const uk = Object.keys(U.days);
        const series = (key, label, color) => ({ label, data: uk.map((d) => U.days[d][key] / 60), backgroundColor: color, stack: 's', borderWidth: 0 });
        new Chart($('udays'), {
            type: 'bar',
            data: { labels: uk.map(dmy), datasets: [series('up', 'läuft', C.clear), series('down', 'gestoppt', C.stop), series('unknown', 'unklar', C.unknown)] },
            options: {
                scales: { x: { stacked: true, grid: { display: false }, ticks: { maxRotation: 0 } }, y: { stacked: true, max: 24, grid: { color: C.line }, ticks: { stepSize: 6, callback: (v) => v + ' h' } } },
                plugins: {
                    avgLine: avgLine(mean(uk.map((d) => U.days[d].up / 60)), (v) => 'Ø ' + nf(v, 1) + ' h läuft'),
                    legend: { display: true, position: 'bottom', labels: { boxWidth: 12, boxHeight: 12 } },
                    tooltip: {
                        enabled: false,
                        external: externalTooltip((i) => {
                            const v = U.days[uk[i]];
                            return `${wdOf(uk[i])}, ${dmy(uk[i])}<ul><li>läuft<span>${dh(v.up)}</span></li><li>gestoppt<span>${dh(v.down)}</span></li>` +
                                `<li>unklar<span>${dh(v.unknown)}</span></li><li>Neustarts mit Stopp<span>${v.restarts}</span></li><li>ohne Stopp<span>${v.crashes}</span></li></ul>`;
                        }),
                    },
                },
            },
        });
        $('downs').innerHTML = U.downtimes.filter((x) => x.seconds > 600).reverse().map((x) => `<tr><td>${wdOf(x.from)}, ${dmy(x.from)}</td><td>${dmy(x.to)}</td>` +
            `<td class="num">${hm(x.seconds)}</td><td>${x.kind === 'stop' ? 'gestoppt' : 'unklar, keine Stopp-Zeile'}</td></tr>`).join('');
    }

    // Statistikdateien. Werte aus anderen Quellen (später eine Mod) tragen
    // den Namen der Quelle vorn, etwa "mod.afk_seconds", und kommen hier dazu.
    const km = (v) => nf(v / 100000, 1) + ' km';
    const count = (v) => nf(v, 0);
    const metrics = [
        ['play_time_seconds', 'Spielzeit seit Weltstart', hrs],
        ['on_foot_cm', 'Zu Fuß', km],
        ['fly_cm', 'Geflogen', km],
        ['used', 'Blöcke gesetzt und Items benutzt', count],
        ['mined', 'Blöcke abgebaut', count],
        ['jumps', 'Sprünge', count],
    ].filter(([k]) => R.stats_files.some((s) => s[k] > 0));
    if (metrics.length) {
        tabs($('stabs'), metrics.map(([k, l]) => [k, l]), (k) => {
            const fmt = metrics.find((m) => m[0] === k)[2];
            const all = R.stats_files.map((s) => ({ n: s.name || s.uuid.slice(0, 8), v: s[k] || 0 })).filter((r) => r.v > 0).sort((a, b) => b.v - a.v);
            bars($('statbars'), all.slice(0, 15), fmt, mean(all.map((r) => r.v)), `aller ${all.length} Spieler mit Wert`);
        });
    }

    // Tabellen auf dem Handy: Spaltenkopf in jede Zelle.
    for (const table of document.querySelectorAll('.st-stack')) {
        const heads = [...table.querySelectorAll('thead th')].map((th) => th.textContent);
        for (const row of table.querySelectorAll('tbody tr')) {
            [...row.cells].forEach((c, i) => (c.dataset.l = heads[i] || ''));
        }
    }
}
