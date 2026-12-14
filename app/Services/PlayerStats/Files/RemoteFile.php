<?php

declare(strict_types=1);

namespace App\Services\PlayerStats\Files;

use DateTimeImmutable;

/** Eine Datei in einem Ordner des Minecraft-Servers. */
final readonly class RemoteFile
{
    public function __construct(
        public string $name,
        public int $size,
        public ?DateTimeImmutable $modifiedAt,
    ) {}
}
