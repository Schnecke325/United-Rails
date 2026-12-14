<?php

declare(strict_types=1);

namespace App\Services\PlayerStats;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Liest ein NeoForge-Serverlog und gibt die Ereignisse zurück, die für die
 * Spielerstatistik zählen.
 *
 * Jede Zeile beginnt mit Datum und Uhrzeit, etwa "[13Dec2026 14:59:05.867]".
 * Das Datum kommt also aus der Zeile selbst, nicht aus dem Dateinamen.
 *
 * Bewusst nicht ausgewertet wird "<Name> joined the game": Dort steht der
 * Anzeigename samt Präfix aus Mods, der beliebiger Text sein kann. Stattdessen
 * gelten die Zeilen, die den echten Kontonamen enthalten:
 *
 *  - PlayerList: "<Name>[/ip:port] logged in with entity id ..."  (Beitritt)
 *  - ServerGamePacketListenerImpl: "<Name> lost connection: ..."   (Verlassen)
 *  - "UUID of player <Name> is <uuid>"                            (Zuordnung)
 */
final class LogParser
{
    private const LINE = '/^\[(\d{2})([A-Za-z]{3})(\d{4}) (\d{2}):(\d{2}):(\d{2})(?:\.(\d{1,3}))?\] \[([^\]]*)\] \[([^\]]*)\]: (.*)$/';

    private const MONTHS = [
        'Jan' => 1, 'Feb' => 2, 'Mar' => 3, 'Apr' => 4, 'May' => 5, 'Jun' => 6,
        'Jul' => 7, 'Aug' => 8, 'Sep' => 9, 'Oct' => 10, 'Nov' => 11, 'Dec' => 12,
    ];

    private const NAME = '[A-Za-z0-9_]{1,16}';

    private readonly DateTimeZone $timezone;

    private readonly DateTimeZone $utc;

    /** @param  string  $timezone  Zeitzone, in der der Server schreibt. */
    public function __construct(string $timezone = 'UTC')
    {
        $this->timezone = new DateTimeZone($timezone);
        $this->utc = new DateTimeZone('UTC');
    }

    public function parse(string $content): ParsedLog
    {
        $events = [];
        $first = null;
        $last = null;

        foreach (preg_split('/\r?\n/', $content) ?: [] as $line) {
            if ($line === '' || $line[0] !== '[') {
                continue;
            }
            if (! preg_match(self::LINE, $line, $m)) {
                continue;
            }

            $time = $this->time($m);
            if ($time === null) {
                continue;
            }
            $first ??= $time;
            $last = $time;

            $event = $this->event($time, $m[8], $m[9], $m[10]);
            if ($event !== null) {
                $events[] = $event;
            }
        }

        return new ParsedLog($events, $first, $last);
    }

    /** @param  array<int, string>  $m */
    private function time(array $m): ?DateTimeImmutable
    {
        $month = self::MONTHS[$m[2]] ?? null;
        if ($month === null) {
            return null;
        }

        $local = DateTimeImmutable::createFromFormat(
            '!Y-n-d H:i:s',
            sprintf('%s-%d-%s %s:%s:%s', $m[3], $month, $m[1], $m[4], $m[5], $m[6]),
            $this->timezone,
        );

        return $local === false ? null : $local->setTimezone($this->utc);
    }

    private function event(DateTimeImmutable $time, string $thread, string $logger, string $message): ?LogEvent
    {
        if (str_starts_with($message, 'ModLauncher running:')) {
            return new LogEvent(LogEvent::SERVER_START, $time);
        }

        if ($thread !== 'Server thread/INFO' && ! str_starts_with($thread, 'User Authenticator')) {
            return null;
        }

        if (str_starts_with($logger, 'net.minecraft.server.MinecraftServer') && $message === 'Stopping server') {
            return new LogEvent(LogEvent::SERVER_STOP, $time);
        }

        if (str_starts_with($logger, 'net.minecraft.server.network.ServerLoginPacketListenerImpl')
            && preg_match('/^UUID of player ('.self::NAME.') is ([0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})$/', $message, $m)) {
            return new LogEvent(LogEvent::PLAYER_UUID, $time, $m[1], $m[2]);
        }

        if (str_starts_with($logger, 'net.minecraft.server.players.PlayerList')
            && preg_match('/^('.self::NAME.')\[[^\]]*\] logged in with entity id /', $message, $m)) {
            return new LogEvent(LogEvent::PLAYER_JOIN, $time, $m[1]);
        }

        if (str_starts_with($logger, 'net.minecraft.server.network.ServerGamePacketListenerImpl')
            && preg_match('/^('.self::NAME.') lost connection: /', $message, $m)) {
            return new LogEvent(LogEvent::PLAYER_LEAVE, $time, $m[1]);
        }

        return null;
    }
}
