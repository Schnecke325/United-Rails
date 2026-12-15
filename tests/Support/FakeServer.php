<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * Baut einen Serverordner mit Logs, Statistikdateien und usercache.json in
 * einem temporären Verzeichnis. Namen und Adressen sind ausgedacht.
 */
final class FakeServer
{
    public const ALEX = '11111111-1111-4111-8111-111111111111';

    public const BEA = '22222222-2222-4222-8222-222222222222';

    public const CARL = '33333333-3333-4333-8333-333333333333';

    public readonly string $root;

    public function __construct()
    {
        $this->root = sys_get_temp_dir().'/fake-server-'.bin2hex(random_bytes(4));
        mkdir($this->root.'/logs', 0777, true);
        mkdir($this->root.'/cur-s7/stats', 0777, true);
    }

    public static function line(string $time, string $thread, string $logger, string $message): string
    {
        return "[{$time}] [{$thread}] [{$logger}]: {$message}";
    }

    public static function start(string $time): string
    {
        return self::line($time, 'main/INFO', 'cpw.mods.modlauncher.Launcher/MODLAUNCHER', 'ModLauncher running: args [--launchTarget, forgeserver]');
    }

    public static function stop(string $time): string
    {
        return self::line($time, 'Server thread/INFO', 'net.minecraft.server.MinecraftServer/', 'Stopping server');
    }

    /** @return list<string> */
    public static function join(string $time, string $name, string $uuid, string $prefix = ''): array
    {
        return [
            self::line($time, 'User Authenticator #1/INFO', 'net.minecraft.server.network.ServerLoginPacketListenerImpl/', "UUID of player {$name} is {$uuid}"),
            self::line($time, 'Server thread/INFO', 'net.minecraft.server.players.PlayerList/', "{$name}[/192.0.2.1:5555] logged in with entity id 7 at (0.5, 64.0, 0.5)"),
            self::line($time, 'Server thread/INFO', 'net.minecraft.server.MinecraftServer/', trim($prefix.' '.$name).' joined the game'),
        ];
    }

    /** @return list<string> */
    public static function leave(string $time, string $name): array
    {
        return [
            self::line($time, 'Server thread/INFO', 'net.minecraft.server.network.ServerGamePacketListenerImpl/', "{$name} lost connection: Disconnected"),
            self::line($time, 'Server thread/INFO', 'net.minecraft.server.MinecraftServer/', "{$name} left the game"),
        ];
    }

    /** @param  list<string|list<string>>  $lines */
    public function log(string $file, array $lines, ?int $mtime = null): void
    {
        $text = implode("\n", array_merge(...array_map(fn ($l) => (array) $l, $lines)))."\n";
        $path = $this->root.'/logs/'.$file;
        file_put_contents($path, str_ends_with($file, '.gz') ? gzencode($text) : $text);
        if ($mtime !== null) {
            touch($path, $mtime);
        }
    }

    public function stats(string $uuid, int $playTicks, int $walkCm): void
    {
        file_put_contents($this->root."/cur-s7/stats/{$uuid}.json", json_encode([
            'stats' => [
                'minecraft:custom' => ['minecraft:play_time' => $playTicks, 'minecraft:walk_one_cm' => $walkCm],
                'minecraft:mined' => ['minecraft:stone' => 10, 'minecraft:dirt' => 5],
            ],
            'DataVersion' => 3955,
        ]));
    }

    /** @param  array<string, string>  $names */
    public function usercache(array $names): void
    {
        $rows = [];
        foreach ($names as $uuid => $name) {
            $rows[] = ['name' => $name, 'uuid' => $uuid, 'expiresOn' => '2027-01-01 00:00:00 +0000'];
        }
        file_put_contents($this->root.'/usercache.json', json_encode($rows));
    }

    /**
     * Dateien der Server-Mod.
     *
     * @param  list<array<string, mixed>|string>  $lines  Arrays werden zu JSON, Strings bleiben roh.
     */
    public function modSessions(string $day, array $lines): void
    {
        @mkdir($this->root.'/unitedrails-stats');
        $text = implode("\n", array_map(fn ($l) => is_string($l) ? $l : json_encode($l), $lines))."\n";
        file_put_contents($this->root."/unitedrails-stats/sessions-{$day}.jsonl", $text);
    }

    /** @param  list<array<string, mixed>>  $sessions */
    public function modOnline(array $sessions): void
    {
        @mkdir($this->root.'/unitedrails-stats');
        file_put_contents($this->root.'/unitedrails-stats/online.json', json_encode(['v' => 1, 'sessions' => $sessions]));
    }

    /** @return array<string, mixed> */
    public static function modSession(string $uuid, string $name, string $start, string $end, int $active, int $afk, int $rideActive = 0, int $rideAfk = 0, string $reason = 'logout'): array
    {
        return [
            'v' => 1, 'uuid' => $uuid, 'name' => $name, 'start' => $start, 'end' => $end, 'end_reason' => $reason,
            'active_s' => $active, 'afk_s' => $afk, 'ride_active_s' => $rideActive, 'ride_afk_s' => $rideAfk,
        ];
    }

    public function remove(string $relative): void
    {
        @unlink($this->root.'/'.$relative);
    }

    public function cleanup(): void
    {
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->root, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($it as $f) {
            $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
        }
        rmdir($this->root);
    }
}
