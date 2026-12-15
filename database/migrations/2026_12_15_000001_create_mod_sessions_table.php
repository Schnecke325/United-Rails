<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sitzungen aus der Server-Mod (Ordner unitedrails-stats/ auf dem Server).
 *
 * Die Mod liefert je Sitzung aktive Zeit, AFK-Zeit und davon die Zeit, die der
 * Spieler sitzend mitgefahren ist. Der Import trägt die AFK-Zeit zusätzlich in
 * play_sessions.afk_seconds ein, passend zur Sitzung aus den Logs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mod_sessions', function (Blueprint $table) {
            $table->id();
            $table->uuid('player_uuid');
            $table->timestamp('started_at');
            $table->timestamp('ended_at');
            // logout, stop, crash, oder open, solange der Spieler online ist.
            $table->string('end_reason', 8);
            $table->unsignedInteger('active_seconds');
            $table->unsignedInteger('afk_seconds');
            $table->unsignedInteger('ride_active_seconds');
            $table->unsignedInteger('ride_afk_seconds');
            $table->timestamps();
            $table->unique(['player_uuid', 'started_at']);
            $table->index('ended_at');
        });

        Schema::create('imported_mod_files', function (Blueprint $table) {
            $table->id();
            $table->string('filename')->unique();
            $table->unsignedBigInteger('size');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('imported_mod_files');
        Schema::dropIfExists('mod_sessions');
    }
};
