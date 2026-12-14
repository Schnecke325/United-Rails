<?php

declare(strict_types=1);

namespace App\Services\PlayerStats;

use DateTimeImmutable;

/**
 * Eine Sitzung eines Spielers, vom Beitritt bis zum Verlassen.
 *
 * Alle Zeiten in UTC. Ist $end null, ist der Spieler gerade online.
 */
final class PlaySession
{
    /** Spieler hat den Server normal verlassen. */
    public const END_LEFT = 'left';

    /** Server wurde gestoppt, etwa beim nächtlichen Neustart. */
    public const END_STOP = 'stop';

    /** Server lief ohne "Stopping server" neu an, meist ein Absturz. */
    public const END_CRASH = 'crash';

    /** Erneuter Beitritt ohne vorheriges Verlassen im Log. */
    public const END_REJOIN = 'rejoin';

    public function __construct(
        public readonly string $uuid,
        public string $name,
        public readonly DateTimeImmutable $start,
        public ?DateTimeImmutable $end = null,
        public ?string $endReason = null,
    ) {}

    public function isOpen(): bool
    {
        return $this->end === null;
    }

    /** Dauer in Sekunden; offene Sitzungen bis $now. */
    public function seconds(?DateTimeImmutable $now = null): int
    {
        $end = $this->end ?? $now ?? new DateTimeImmutable;

        return max(0, $end->getTimestamp() - $this->start->getTimestamp());
    }
}
