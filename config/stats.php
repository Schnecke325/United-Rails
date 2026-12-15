<?php

declare(strict_types=1);

/**
 * Spielerstatistik für den Minecraft-Server.
 *
 * Die Daten kommen über die Client-API des Pterodactyl-Panels beim
 * Server-Hoster. Zugangsdaten stehen nur in .env.
 */
return [

    'pterodactyl' => [
        // Basis-URL des Panels, ohne /api am Ende.
        'url' => rtrim((string) env('PTERODACTYL_URL', ''), '/'),
        // Client-API-Schlüssel (ptlc_...), im Panel unter Konto angelegt.
        'api_key' => env('PTERODACTYL_API_KEY', ''),
        // Kurze Server-ID aus der Adresse im Panel.
        'server_id' => env('PTERODACTYL_SERVER_ID', ''),
        'timeout' => (int) env('PTERODACTYL_TIMEOUT', 30),
    ],

    // Ordner auf dem Server, relativ zum Serververzeichnis.
    'logs_directory' => env('STATS_LOGS_DIRECTORY', '/logs'),
    'world_directory' => env('STATS_WORLD_DIRECTORY', '/cur-s7'),
    'usercache_file' => env('STATS_USERCACHE_FILE', '/usercache.json'),
    // Hierhin schreibt die Server-Mod (server-mod/ im Repository).
    'mod_directory' => env('STATS_MOD_DIRECTORY', '/unitedrails-stats'),

    // Zeitzone, in der der Server ins Log schreibt. Beim Hoster ist das UTC.
    'log_timezone' => env('STATS_LOG_TIMEZONE', 'UTC'),

    // Anzeige immer in deutscher Zeit.
    'display_timezone' => 'Europe/Berlin',

    // Vorläufiger Zugang zur Seite, bis es eine Anmeldung gibt. Leer: Seite aus.
    'access_code' => env('STATS_ACCESS_CODE', ''),

    // Wie lange die fertige Auswertung im Cache bleibt.
    'cache_minutes' => (int) env('STATS_CACHE_MINUTES', 10),

    // Zeitraum, den die Seite auswertet, in Tagen rückwärts ab heute. 0 = alles.
    'range_days' => (int) env('STATS_RANGE_DAYS', 0),
];
