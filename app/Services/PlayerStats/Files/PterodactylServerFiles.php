<?php

declare(strict_types=1);

namespace App\Services\PlayerStats\Files;

use DateTimeImmutable;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Http\Client\PendingRequest;
use RuntimeException;

/**
 * Dateizugriff über die Client-API des Pterodactyl-Panels.
 *
 * Textdateien kommen über /files/contents. Gepackte Dateien über
 * /files/download: Das Panel gibt eine kurz gültige, signierte Adresse auf
 * dem Node zurück, von der die Datei unverändert geladen wird.
 */
final class PterodactylServerFiles implements ServerFiles
{
    public function __construct(
        private readonly Http $http,
        private readonly string $baseUrl,
        private readonly string $apiKey,
        private readonly string $serverId,
        private readonly int $timeout = 30,
    ) {
        if ($baseUrl === '' || $apiKey === '' || $serverId === '') {
            throw new RuntimeException('PTERODACTYL_URL, PTERODACTYL_API_KEY und PTERODACTYL_SERVER_ID müssen gesetzt sein.');
        }
    }

    public function list(string $directory): array
    {
        $response = $this->client()->get($this->endpoint('files/list'), ['directory' => $directory]);
        if ($response->status() === 404) {
            return [];
        }
        $response->throw();

        $files = [];
        foreach ($response->json('data', []) as $item) {
            $a = $item['attributes'] ?? [];
            if (! ($a['is_file'] ?? false) || ($a['is_symlink'] ?? false)) {
                continue;
            }
            $modified = isset($a['modified_at']) ? (new DateTimeImmutable($a['modified_at']))->setTimezone(new \DateTimeZone('UTC')) : null;
            $files[] = new RemoteFile((string) $a['name'], (int) ($a['size'] ?? 0), $modified);
        }

        return $files;
    }

    public function read(string $path): string
    {
        if (! str_ends_with($path, '.gz')) {
            return $this->client()
                ->get($this->endpoint('files/contents'), ['file' => $path])
                ->throw()
                ->body();
        }

        $url = $this->client()
            ->get($this->endpoint('files/download'), ['file' => $path])
            ->throw()
            ->json('attributes.url');
        if (! is_string($url) || $url === '') {
            throw new RuntimeException("Keine Download-Adresse für {$path}.");
        }

        return $this->http->timeout($this->timeout)->get($url)->throw()->body();
    }

    private function client(): PendingRequest
    {
        return $this->http
            ->withToken($this->apiKey)
            ->accept('Application/vnd.pterodactyl.v1+json')
            ->timeout($this->timeout)
            ->retry(2, 500, throw: false);
    }

    private function endpoint(string $path): string
    {
        return $this->baseUrl.'/api/client/servers/'.rawurlencode($this->serverId).'/'.$path;
    }
}
