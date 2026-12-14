<?php

declare(strict_types=1);

namespace App\Services\PlayerStats;

/**
 * Entpackt .log.gz-Dateien.
 *
 * Wird der Server beim Archivieren hart beendet, bleibt eine abgeschnittene
 * Datei zurück. gzdecode() verwirft die dann ganz. Hier wird so viel entpackt,
 * wie lesbar ist, damit die Zeilen bis zum Abbruch nicht verloren gehen.
 */
final class Gzip
{
    public static function decode(string $bytes): string
    {
        $full = @gzdecode($bytes);
        if ($full !== false) {
            return $full;
        }

        $context = @inflate_init(ZLIB_ENCODING_GZIP);
        if ($context === false) {
            return '';
        }

        $out = '';
        foreach (str_split($bytes, 8192) as $chunk) {
            $part = @inflate_add($context, $chunk, ZLIB_SYNC_FLUSH);
            if ($part === false) {
                break;
            }
            $out .= $part;
        }

        // Eine angefangene letzte Zeile ist unvollständig und fliegt raus.
        $cut = strrpos($out, "\n");

        return $cut === false ? '' : substr($out, 0, $cut + 1);
    }
}
