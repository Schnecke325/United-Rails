<?php

declare(strict_types=1);

namespace App\Services\PlayerStats;

use DateTimeImmutable;

/**
 * Ein für die Statistik relevantes Ereignis aus dem Server-Log.
 *
 * Die IP-Adresse, die in denselben Zeilen steht, wird bewusst nicht
 * übernommen.
 */
final readonly class LogEvent
{
    public const SERVER_START = 'start';

    public const SERVER_STOP = 'stop';

    public const PLAYER_UUID = 'uuid';

    public const PLAYER_JOIN = 'join';

    public const PLAYER_LEAVE = 'leave';

    public function __construct(
        public string $type,
        public DateTimeImmutable $time,
        public ?string $name = null,
        public ?string $uuid = null,
    ) {}
}
