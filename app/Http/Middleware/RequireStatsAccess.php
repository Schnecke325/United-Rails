<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Vorläufiger Schutz der Statistikseite über einen Zugangscode aus .env.
 *
 * Ist kein Code gesetzt, gibt es die Seite nicht (404). Wer den Code einmal
 * richtig eingibt, bleibt für die Dauer der Sitzung freigeschaltet. Wird
 * später eine Anmeldung mit Rollen gebaut, ersetzt deren Middleware diese
 * hier, die Seite selbst bleibt gleich.
 */
final class RequireStatsAccess
{
    public const SESSION_KEY = 'stats_access';

    public function handle(Request $request, Closure $next): Response
    {
        $code = (string) config('stats.access_code');
        if ($code === '') {
            abort(404);
        }

        // Der Wert in der Sitzung hängt am Code. Ein neuer Code sperrt alle aus.
        if (! hash_equals(self::fingerprint($code), (string) $request->session()->get(self::SESSION_KEY))) {
            return redirect()->route('admin.statistiken.zugang');
        }

        return $next($request);
    }

    public static function fingerprint(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }
}
