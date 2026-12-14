<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tabellen der Spielerstatistik.
 *
 * Grundlage sind die gespeicherten Logereignisse (log_events). Sitzungen und
 * Serverläufe werden bei jedem Import daraus neu berechnet, damit eine
 * Sitzung, die über mehrere Logdateien läuft, richtig zusammenkommt.
 *
 * player_stats ist bewusst allgemein gehalten (Quelle, Schlüssel, Wert).
 * Heute schreibt nur der Import der Minecraft-Statistikdateien hinein
 * (source = "stats"). Eine spätere Server-Mod kann eigene Werte mit eigener
 * Quelle ablegen, ohne dass das Schema sich ändert.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('players', function (Blueprint $table) {
            $table->uuid('uuid')->primary();
            $table->string('name', 16)->nullable();
            $table->timestamp('first_seen')->nullable();
            $table->timestamp('last_seen')->nullable();
            // Spieler, die nicht in der Statistik auftauchen möchten.
            $table->boolean('hidden')->default(false);
            $table->timestamps();
        });

        Schema::create('imported_logs', function (Blueprint $table) {
            $table->id();
            // sha1 der ersten Logzeile. Bleibt gleich, wenn latest.log später
            // als YYYY-MM-DD-N.log.gz archiviert und dabei umbenannt wird.
            $table->string('identity', 40)->unique();
            $table->string('filename');
            $table->unsignedBigInteger('size');
            $table->timestamp('first_at')->nullable();
            $table->timestamp('last_at')->nullable();
            // false, solange die Datei noch latest.log ist und wächst.
            $table->boolean('complete')->default(false);
            $table->timestamps();
            $table->index(['first_at']);
        });

        Schema::create('log_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('imported_log_id')->constrained('imported_logs')->cascadeOnDelete();
            $table->string('type', 8);
            $table->timestamp('occurred_at');
            $table->string('name', 16)->nullable();
            $table->uuid('uuid')->nullable();
            $table->index(['imported_log_id', 'occurred_at']);
        });

        Schema::create('play_sessions', function (Blueprint $table) {
            $table->id();
            $table->uuid('player_uuid');
            $table->timestamp('started_at');
            // null: Spieler ist gerade online.
            $table->timestamp('ended_at')->nullable();
            $table->unsignedInteger('duration')->nullable();
            $table->string('end_reason', 8)->nullable();
            // Bleibt leer, bis eine Server-Mod AFK-Zeit liefert.
            $table->unsignedInteger('afk_seconds')->nullable();
            $table->timestamps();
            $table->unique(['player_uuid', 'started_at']);
            $table->index('started_at');
        });

        Schema::create('server_runs', function (Blueprint $table) {
            $table->id();
            $table->timestamp('started_at')->unique();
            $table->timestamp('ended_at')->nullable();
            $table->string('end_reason', 8)->nullable();
            $table->timestamps();
        });

        Schema::create('player_stats', function (Blueprint $table) {
            $table->id();
            $table->uuid('player_uuid');
            $table->string('source', 16);
            $table->string('key', 64);
            $table->bigInteger('value');
            $table->timestamp('recorded_at')->nullable();
            $table->timestamps();
            $table->unique(['player_uuid', 'source', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('player_stats');
        Schema::dropIfExists('server_runs');
        Schema::dropIfExists('play_sessions');
        Schema::dropIfExists('log_events');
        Schema::dropIfExists('imported_logs');
        Schema::dropIfExists('players');
    }
};
