# Spielerstatistik

Interne Seite unter `/admin/statistiken`. Sie wertet die Logs des Minecraft-Servers
und die Minecraft-Statistikdateien aus. Eine Mod auf dem Server ist dafür nicht nötig.

## Was ausgewertet wird

- **Logs** (`/logs/latest.log` und `/logs/YYYY-MM-DD-N.log.gz`): Beitritt, Verlassen,
  Serverstart und Serverstopp. Daraus entstehen Sitzungen und die Server-Laufzeit.
- **Statistikdateien** (`/cur-s7/stats/<uuid>.json`): Spielzeit seit Weltstart,
  Strecken, abgebaute und gesetzte Blöcke.
- **usercache.json**: Namen zu UUIDs, auch für Spieler, die in den Logs fehlen.

Wichtig beim Lesen der Zahlen:

- AFK zählt als online. Die Logs sagen nicht, ob jemand spielt.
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

## Platz für eine spätere Mod

- `player_stats` speichert Werte als Spieler, Quelle, Schlüssel, Wert. Die
  Statistikdateien schreiben mit der Quelle `stats`. Eine Mod kann eigene Werte mit
  eigener Quelle ablegen, etwa `mod` und `afk_seconds`, ohne neue Migration. Die
  Seite bekommt sie als `mod.afk_seconds` mitgeliefert.
- `play_sessions.afk_seconds` ist vorbereitet und bleibt leer, bis eine Mod liefert.
  Der Import berechnet Sitzungen neu, lässt diese Spalte aber stehen.

## Aufbau im Code

- `app/Services/PlayerStats/LogParser.php`: liest Logzeilen.
- `SessionBuilder.php`: baut Sitzungen und Serverläufe.
- `StatsCalculator.php`: rechnet alle Kennzahlen.
- `StatsImporter.php`: holt Dateien und schreibt die Datenbank.
- `StatsReport.php`: liefert die Auswertung an die Seite, mit Datei-Cache.
- `Files/PterodactylServerFiles.php`: Zugriff über die Panel-API.
