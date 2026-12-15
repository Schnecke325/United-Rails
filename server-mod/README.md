# United Rails Statistik, Server-Mod

Kleine Mod nur für den Minecraft-Server (NeoForge 1.21.1). Spieler brauchen sie
nicht, sie kommt nicht ins Modpack.

## Was sie misst

Je Sitzung eines Spielers:

- **aktive Zeit** und **AFK-Zeit**
- davon jeweils die Zeit, die er **sitzend mitgefahren** ist (Zug, Lore, Pferd, Boot)

Als AFK gilt, wer länger als 5 Minuten nichts tut. Dann zählt die ganze Pause als
AFK, auch die ersten 5 Minuten. Kürzere Pausen zählen als aktiv.

Als Aktivität zählt: laufen, sich umsehen, Chat, Befehle, Blöcke abbauen oder
setzen, Klicks auf Blöcke, Gegenstände und Tiere, Angriffe. Wer sitzend mitfährt,
wird vom Fahrzeug bewegt und beim Kurvenfahren mitgedreht. Dort zählen deshalb
nur Hoch- und Runterschauen, die Steuertasten und Aktionen.

Die Mod speichert keine IP-Adressen und öffnet keinen Port.

## Wohin sie schreibt

In den Ordner `unitedrails-stats/` im Serververzeichnis, neben `logs/`:

- `sessions-JJJJ-MM-TT.jsonl`: eine Zeile je beendeter Sitzung, Datum in UTC
- `online.json`: wer gerade online ist, jede Minute neu

Beispielzeile:

```json
{"v":1,"uuid":"…","name":"Spieler","start":"2026-12-15T14:00:03Z","end":"2026-12-15T16:10:00Z","active_s":5400,"afk_s":2397,"ride_active_s":600,"ride_afk_s":1200,"end_reason":"logout"}
```

`end_reason` ist `logout`, `stop` (Server sauber beendet) oder `crash` (Server
abgestürzt, Stand der letzten Minute). Die Webseite holt die Dateien mit
`php artisan stats:import` über die Panel-API ab, siehe `docs/STATISTIK.md`.

## Einstellung

`cur-s7/serverconfig/unitedrails_stats-server.toml` entsteht beim ersten Start:

```toml
afkMinutes = 5
```

## Bauen

Die JAR baut GitHub Actions bei jeder Änderung in diesem Ordner
(Workflow „Server-Mod“, unter „Artifacts“). Von Hand: `./gradlew build`,
Ergebnis in `build/libs/`. Braucht Java 21.
