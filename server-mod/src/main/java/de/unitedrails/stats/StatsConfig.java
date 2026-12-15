package de.unitedrails.stats;

import net.neoforged.neoforge.common.ModConfigSpec;

/** Einstellungen, landen in {@code <welt>/serverconfig/unitedrails_stats-server.toml}. */
public final class StatsConfig {
    public static final ModConfigSpec SPEC;
    public static final ModConfigSpec.IntValue AFK_MINUTES;

    static {
        ModConfigSpec.Builder builder = new ModConfigSpec.Builder();
        AFK_MINUTES = builder
                .comment("Nach so vielen Minuten ohne Bewegung, Umsehen oder Aktion gilt ein Spieler als AFK.",
                        "Die ganze Pause zählt dann als AFK, auch die ersten Minuten.")
                .defineInRange("afkMinutes", 5, 1, 60);
        SPEC = builder.build();
    }

    private StatsConfig() {}

    static long afkThresholdMillis() {
        int minutes = 5;
        try {
            if (SPEC.isLoaded()) {
                minutes = AFK_MINUTES.get();
            }
        } catch (IllegalStateException ignored) {
            // Konfiguration noch nicht geladen, Standardwert nehmen.
        }
        return minutes * 60_000L;
    }
}
