package de.unitedrails.stats;

/** Zeit in Millisekunden, aufgeteilt in gesamt und davon sitzend mitgefahren. */
final class TimeBuckets {
    long total;
    long riding;

    void add(long millis, boolean ridingNow) {
        total += millis;
        if (ridingNow) {
            riding += millis;
        }
    }

    /** Schiebt alles nach {@code target} und leert diesen Topf. */
    void moveTo(TimeBuckets target) {
        target.total += total;
        target.riding += riding;
        total = 0;
        riding = 0;
    }

    TimeBuckets copy() {
        TimeBuckets c = new TimeBuckets();
        c.total = total;
        c.riding = riding;
        return c;
    }
}
