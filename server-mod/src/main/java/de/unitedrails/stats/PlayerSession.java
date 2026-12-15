package de.unitedrails.stats;

import java.time.Instant;
import java.util.UUID;

/**
 * Eine laufende Sitzung eines Spielers.
 *
 * Jede Sekunde wird geprüft, ob er etwas getan hat. Zeit ohne Aktivität wandert
 * erst in einen Wartetopf. Kommt er vor Ablauf der AFK-Schwelle zurück, zählt die
 * Pause als aktiv. Dauert sie länger, zählt die ganze Pause als AFK.
 */
final class PlayerSession {
    final UUID uuid;
    final String name;
    final Instant start;

    final TimeBuckets active = new TimeBuckets();
    final TimeBuckets afk = new TimeBuckets();
    private final TimeBuckets pending = new TimeBuckets();

    private long lastSampleAt;
    private long lastActivityAt;

    // Stand der letzten Probe, um Bewegung und Umsehen zu erkennen.
    double x;
    double y;
    double z;
    float yRot;
    float xRot;
    boolean hasPosition;

    PlayerSession(UUID uuid, String name, long nowMillis) {
        this.uuid = uuid;
        this.name = name;
        this.start = Instant.ofEpochMilli(nowMillis);
        this.lastSampleAt = nowMillis;
        this.lastActivityAt = nowMillis;
    }

    void markActive(long nowMillis) {
        lastActivityAt = nowMillis;
    }

    /** Verbucht die Zeit seit der letzten Probe. */
    void sample(long nowMillis, boolean riding, long afkThreshold) {
        long delta = Math.max(0, nowMillis - lastSampleAt);
        boolean activeInInterval = lastActivityAt >= lastSampleAt;
        lastSampleAt = nowMillis;

        if (activeInInterval) {
            pending.moveTo(active);
            active.add(delta, riding);
            return;
        }
        pending.add(delta, riding);
        if (nowMillis - lastActivityAt >= afkThreshold) {
            pending.moveTo(afk);
        }
    }

    /** Werte für die Ausgabe. Eine noch offene kurze Pause zählt als aktiv. */
    Snapshot snapshot(long nowMillis, boolean riding, long afkThreshold) {
        sample(nowMillis, riding, afkThreshold);
        TimeBuckets a = active.copy();
        TimeBuckets f = afk.copy();
        pending.copy().moveTo(a);
        return new Snapshot(this, Instant.ofEpochMilli(nowMillis), a, f);
    }

    record Snapshot(PlayerSession session, Instant end, TimeBuckets active, TimeBuckets afk) {}
}
