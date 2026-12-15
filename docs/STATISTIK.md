# Spielerstatistik

Interne Seite unter `/admin/statistiken`. Sie wertet die Logs des Minecraft-Servers
und die Minecraft-Statistikdateien aus. Dafür ist keine Mod nötig. Die AFK-Zeit
liefert zusätzlich eine kleine Server-Mod, siehe unten.

## Was ausgewertet wird

- **Logs** (`/logs/latest.log` und `/logs/YYYY-MM-DD-N.log.gz`): Beitritt, Verlassen,
  Serverstart und Serverstopp. Daraus entstehen Sitzungen und die Server-Laufzeit.
- **Statistikdateien** (`/cur-s7/stats/<uuid>.json`): Spielzeit seit Weltstart,
  Strecken, abgebaute und gesetzte Blöcke.
- **usercache.json**: Namen zu UUIDs, auch für Spieler, die in den Logs fehlen.
- **Server-Mod** (`/unitedrails-stats/`): aktive Zeit, AFK-Zeit und Mitfahrzeit je
  Sitzung. Fehlt der Ordner, läuft der Import trotzdem, der Abschnitt „Aktiv und
  AFK“ zeigt dann einen Hinweis.

Wichtig beim Lesen der Zahlen:

- In den Logs zählt AFK als online. Die Logs sagen nicht, ob jemand spielt. Das
  kann nur die Server-Mod.
- Der Server schreibt in UTC. Angezeigt wird deutsche Zeit, mit Sommerzeit.
- Gezählt wird über den echten Kontonamen und die UUID, nicht über die Zeile
  „… joined the game“. Dort steht der Anzeigename samt Präfix aus Mods.
- IP-Adressen aus den Logs werden nicht gespeichert.
- Der Server behält pro Tag nur acht Archivdateien. Gibt es mehr Neustarts, sind
  ältere Dateien weg. Weil der Import `latest.log` alle 15 Minuten mitliest, fällt
  das künftig kaum noch ins Gewicht.

## Einrichten

1. **API-Schlüssel anlegen.** Im Pterodactyl-Panel des Minecraft-Hosters unter
   Konto, API-Zugangsdaten. Der Schlüssel beginnt mit `ptlc_`.
2. **`.env` ergänzen** (siehe `.env.example`):
   ```
   PTERODACTYL_URL=https://panel.beispiel.de
   PTERODACTYL_API_KEY=ptlc_...
   PTERODACTYL_SERVER_ID=abcd1234
   STATS_ACCESS_CODE=ein-langer-zufälliger-code
   ```
   Die Server-ID ist der kurze Teil in der Adresse des Servers im Panel.
3. **Tabellen anlegen:** `php artisan migrate`
4. **Ersten Import starten:** `php artisan stats:import`. Er gibt aus, wie viele
   Dateien und Sitzungen er gefunden hat.
5. **Cronjob in Plesk** (falls noch nicht da, siehe `DEPLOYMENT.md`): jede Minute
   `php artisan schedule:run`. Der Import läuft darüber alle 15 Minuten.

Ohne API-Zugang geht der erste Import auch von Hand: den Serverordner (mit `logs/`,
`cur-s7/stats/` und `usercache.json`) auf den Webspace laden und
`php artisan stats:import --from=/pfad/zum/ordner` aufrufen.

## Zugang

Vorläufig schützt ein Zugangscode aus `STATS_ACCESS_CODE` die Seite. Wer ihn einmal
eingibt, bleibt für die Sitzung freigeschaltet. Ein neuer Code sperrt alle aus.
Ist der Code leer, gibt es die Seite nicht. Kommt später eine Anmeldung mit Rollen,
ersetzt sie die Middleware `RequireStatsAccess`, die Seite bleibt gleich.

## Spieler ausblenden

```
php artisan stats:hide Spielername
php artisan stats:hide Spielername --undo
```

Ausgeblendete Spieler zählen in Summen und Schnitten mit, erscheinen aber in keiner
Rangliste und keinem Hinweis mit Namen.

## Server-Mod

Code und Beschreibung in `server-mod/` (NeoForge 1.21.1, nur auf dem Server). Die
Mod schreibt Dateien nach `unitedrails-stats/` im Serververzeichnis, der Import
holt sie über dieselbe Panel-API wie die Logs. Ordner per `STATS_MOD_DIRECTORY`
änderbar.

- `mod_sessions`: eine Zeile je Sitzung aus der Mod. Laufende Sitzungen stehen mit
  `end_reason = open` darin und werden bei jedem Import neu geschrieben.
- `imported_mod_files`: welche Tagesdateien schon gelesen sind (Name und Größe).
- `play_sessions.afk_seconds`: der Import trägt die AFK-Zeit an der passenden
  Sitzung aus den Logs ein (gleicher Spieler, Beginn höchstens zwei Minuten
  auseinander).
- `player_stats` mit Quelle `mod`: Summen je Spieler (`active_seconds`,
  `afk_seconds`, `ride_active_seconds`, `ride_afk_seconds`).

Nach dem Update der Webseite einmal `php artisan migrate` ausführen.

## Aufbau im Code

- `app/Services/PlayerStats/LogParser.php`: liest Logzeilen.
- `SessionBuilder.php`: baut Sitzungen und Serverläufe.
- `StatsCalculator.php`: rechnet alle Kennzahlen.
- `StatsImporter.php`: holt Dateien und schreibt die Datenbank.
- `StatsReport.php`: liefert die Auswertung an die Seite, mit Datei-Cache.
- `Files/PterodactylServerFiles.php`: Zugriff über die Panel-API.
- `ModSessionParser.php`: liest die Dateien der Server-Mod.
