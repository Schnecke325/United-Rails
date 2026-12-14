<?php

declare(strict_types=1);

namespace App\Services\PlayerStats;

use DateTimeImmutable;

/** Ergebnis für eine Logdatei: Ereignisse plus erste und letzte Zeitangabe. */
final readonly class ParsedLog
{
    /** @param  list<LogEvent>  $events */
    public function __construct(
        public array $events,
        public ?DateTimeImmutable $firstTime,
        public ?DateTimeImmutable $lastTime,
    ) {}

    public function isEmpty(): bool
    {
        return $this->firstTime === null;
    }
}
