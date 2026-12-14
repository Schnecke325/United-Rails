<?php

declare(strict_types=1);

namespace App\Services\PlayerStats\Files;

use DateTimeImmutable;
use RuntimeException;

/** Liest aus einem lokalen Ordner, der aufgebaut ist wie der Serverordner. */
final class LocalServerFiles implements ServerFiles
{
    public function __construct(private readonly string $root) {}

    public function list(string $directory): array
    {
        $dir = $this->path($directory);
        if (! is_dir($dir)) {
            return [];
        }

        $files = [];
        foreach (scandir($dir) ?: [] as $name) {
            $full = $dir.'/'.$name;
            if ($name === '.' || $name === '..' || ! is_file($full)) {
                continue;
            }
            $files[] = new RemoteFile($name, (int) filesize($full), new DateTimeImmutable('@'.filemtime($full)));
        }

        return $files;
    }

    public function read(string $path): string
    {
        $full = $this->path($path);
        $content = is_file($full) ? file_get_contents($full) : false;
        if ($content === false) {
            throw new RuntimeException("Datei nicht lesbar: {$path}");
        }

        return $content;
    }

    private function path(string $relative): string
    {
        $relative = '/'.ltrim(str_replace('\\', '/', $relative), '/');
        if (str_contains($relative, '/../')) {
            throw new RuntimeException('Ungültiger Pfad.');
        }

        return rtrim($this->root, '/').$relative;
    }
}
