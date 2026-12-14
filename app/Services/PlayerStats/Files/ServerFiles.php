<?php

declare(strict_types=1);

namespace App\Services\PlayerStats\Files;

/**
 * Zugriff auf die Dateien des Minecraft-Servers.
 *
 * Im Betrieb über die Pterodactyl-Client-API, für Tests und einen Import von
 * Hand aus einem lokalen Ordner.
 */
interface ServerFiles
{
    /**
     * Dateien (keine Ordner) in einem Verzeichnis.
     *
     * @return list<RemoteFile>
     */
    public function list(string $directory): array;

    /** Inhalt einer Datei, unverändert, also bei .gz gepackt. */
    public function read(string $path): string;
}
