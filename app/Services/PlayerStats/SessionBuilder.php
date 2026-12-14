<?php

declare(strict_types=1);

namespace App\Services\PlayerStats;

use DateTimeImmutable;

/**
 * Baut aus den Ereignissen mehrerer Logdateien die Spielersitzungen.
 *
 * Die Dateien müssen in zeitlicher Reihenfolge kommen. Eine Sitzung kann über
 * mehrere Dateien laufen, weil der Server um Mitternacht ein neues Log
 * beginnt, ohne neu zu starten.
 *
 * Regeln:
 *  - Spieler werden über die UUID erkannt, nicht über den Namen.
 *  - Fehlt das Verlassen, endet die Sitzung bei "Stopping server" oder, wenn
 *    der Server ohne diese Zeile neu startet, bei der letzten Zeile davor.
 *  - Am Ende noch offene Sitzungen bleiben offen: Diese Spieler sind online,
 *    sofern die letzte Datei latest.log war.
 */
final class SessionBuilder
{
    /** @var list<PlaySession> */
    private array $sessions = [];

    /** @var array<string, PlaySession> offene Sitzung je UUID */
    private array $open = [];

    /** @var array<string, string> zuletzt gesehene UUID je Name */
    private array $uuidByName = [];

    /** @var array<string, string> aktueller Name je UUID */
    private array $nameByUuid = [];

    private ?DateTimeImmutable $lastSeen = null;

    /** @var list<array{start: DateTimeImmutable, end: DateTimeImmutable|null, end_reason: string|null}> Laufzeiten des Servers */
    private array $runs = [];

    private ?int $openRun = null;

    /** Beitritte, deren Name keiner UUID zugeordnet werden konnte. */
    public int $unmatchedJoins = 0;

    public function add(ParsedLog $log): void
    {
        // Datei ohne Startzeile, etwa nach dem Wechsel um Mitternacht: Der
        // Server lief schon und läuft weiter.
        $startsServer = ($log->events[0] ?? null)?->type === LogEvent::SERVER_START;
        if ($this->openRun === null && $log->firstTime !== null && ! $startsServer) {
            $this->openRun($log->firstTime);
        }

        foreach ($log->events as $event) {
            $this->apply($event);
        }

        if ($log->lastTime !== null && ($this->lastSeen === null || $log->lastTime > $this->lastSeen)) {
            $this->lastSeen = $log->lastTime;
        }
    }

    /** @return list<PlaySession> */
    public function sessions(): array
    {
        $sessions = $this->sessions;
        usort($sessions, fn (PlaySession $a, PlaySession $b) => $a->start <=> $b->start);

        return $sessions;
    }

    /** @return array<string, string> Name je UUID, jeweils der zuletzt gesehene */
    public function names(): array
    {
        return $this->nameByUuid;
    }

    /** @return list<array{start: DateTimeImmutable, end: DateTimeImmutable|null, end_reason: string|null}> */
    public function runs(): array
    {
        return $this->runs;
    }

    private function openRun(DateTimeImmutable $at): void
    {
        $this->runs[] = ['start' => $at, 'end' => null, 'end_reason' => null];
        $this->openRun = array_key_last($this->runs);
    }

    private function closeRun(DateTimeImmutable $at, string $reason): void
    {
        if ($this->openRun === null) {
            return;
        }
        $run = &$this->runs[$this->openRun];
        $run['end'] = $at < $run['start'] ? $run['start'] : $at;
        $run['end_reason'] = $reason;
        $this->openRun = null;
    }

    public function lastSeen(): ?DateTimeImmutable
    {
        return $this->lastSeen;
    }

    private function apply(LogEvent $event): void
    {
        switch ($event->type) {
            case LogEvent::SERVER_START:
                // Lief noch jemand, gab es kein sauberes Stoppen.
                $this->closeAll($this->lastSeen ?? $event->time, PlaySession::END_CRASH);
                $this->closeRun($this->lastSeen ?? $event->time, PlaySession::END_CRASH);
                $this->openRun($event->time);
                break;

            case LogEvent::SERVER_STOP:
                $this->closeAll($event->time, PlaySession::END_STOP);
                $this->closeRun($event->time, PlaySession::END_STOP);
                break;

            case LogEvent::PLAYER_UUID:
                $this->uuidByName[strtolower((string) $event->name)] = (string) $event->uuid;
                $this->nameByUuid[(string) $event->uuid] = (string) $event->name;
                break;

            case LogEvent::PLAYER_JOIN:
                $uuid = $this->uuidByName[strtolower((string) $event->name)] ?? null;
                if ($uuid === null) {
                    $this->unmatchedJoins++;
                    break;
                }
                if (isset($this->open[$uuid])) {
                    $this->close($uuid, $event->time, PlaySession::END_REJOIN);
                }
                $session = new PlaySession($uuid, (string) $event->name, $event->time);
                $this->open[$uuid] = $session;
                $this->sessions[] = $session;
                break;

            case LogEvent::PLAYER_LEAVE:
                $uuid = $this->uuidByName[strtolower((string) $event->name)] ?? null;
                if ($uuid !== null && isset($this->open[$uuid])) {
                    $this->close($uuid, $event->time, PlaySession::END_LEFT);
                }
                break;
        }

        $this->lastSeen = $event->time;
    }

    private function closeAll(DateTimeImmutable $at, string $reason): void
    {
        foreach (array_keys($this->open) as $uuid) {
            $this->close($uuid, $at, $reason);
        }
    }

    private function close(string $uuid, DateTimeImmutable $at, string $reason): void
    {
        $session = $this->open[$uuid];
        $session->end = $at < $session->start ? $session->start : $at;
        $session->endReason = $reason;
        unset($this->open[$uuid]);
    }
}
