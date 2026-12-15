package de.unitedrails.stats;

import com.google.gson.JsonArray;
import com.google.gson.JsonElement;
import com.google.gson.JsonObject;
import com.google.gson.JsonParser;
import java.io.IOException;
import java.nio.charset.StandardCharsets;
import java.nio.file.Files;
import java.nio.file.Path;
import java.nio.file.StandardCopyOption;
import java.nio.file.StandardOpenOption;
import java.time.Instant;
import java.time.ZoneOffset;
import java.time.temporal.ChronoUnit;
import java.util.List;
import net.neoforged.fml.loading.FMLPaths;

/**
 * Schreibt die Dateien im Ordner {@code unitedrails-stats/}.
 *
 * <ul>
 *   <li>{@code sessions-YYYY-MM-DD.jsonl}: eine Zeile je beendeter Sitzung, Datum
 *       des Sitzungsendes in UTC.</li>
 *   <li>{@code online.json}: laufende Sitzungen, jede Minute neu geschrieben. Stürzt
 *       der Server ab, werden diese Sitzungen beim nächsten Start mit dem letzten
 *       Stand als beendet eingetragen.</li>
 * </ul>
 */
final class StatsWriter {
    static final int FORMAT_VERSION = 1;

    private final Path directory = FMLPaths.GAMEDIR.get().resolve("unitedrails-stats");

    void appendFinished(PlayerSession.Snapshot s, String endReason) {
        JsonObject line = toJson(s);
        line.addProperty("end_reason", endReason);
        append(line, s.end());
    }

    void writeOnline(List<PlayerSession.Snapshot> sessions) {
        JsonObject root = new JsonObject();
        root.addProperty("v", FORMAT_VERSION);
        root.addProperty("written", iso(Instant.now()));
        JsonArray list = new JsonArray();
        for (PlayerSession.Snapshot s : sessions) {
            list.add(toJson(s));
        }
        root.add("sessions", list);
        try {
            Files.createDirectories(directory);
            Path tmp = directory.resolve("online.json.tmp");
            Files.writeString(tmp, root + "\n", StandardCharsets.UTF_8);
            Files.move(tmp, directory.resolve("online.json"),
                    StandardCopyOption.REPLACE_EXISTING, StandardCopyOption.ATOMIC_MOVE);
        } catch (IOException e) {
            UnitedRailsStats.LOG.warn("online.json nicht geschrieben: {}", e.getMessage());
        }
    }

    void clearOnline() {
        try {
            Files.deleteIfExists(directory.resolve("online.json"));
        } catch (IOException e) {
            UnitedRailsStats.LOG.warn("online.json nicht gelöscht: {}", e.getMessage());
        }
    }

    /** Sitzungen aus online.json eines abgestürzten Laufs als beendet eintragen. */
    void recoverAfterCrash() {
        Path file = directory.resolve("online.json");
        if (!Files.exists(file)) {
            return;
        }
        int recovered = 0;
        try {
            JsonObject root = JsonParser.parseString(Files.readString(file, StandardCharsets.UTF_8)).getAsJsonObject();
            for (JsonElement element : root.getAsJsonArray("sessions")) {
                JsonObject line = element.getAsJsonObject();
                line.addProperty("end_reason", "crash");
                append(line, Instant.parse(line.get("end").getAsString()));
                recovered++;
            }
        } catch (Exception e) {
            UnitedRailsStats.LOG.warn("online.json vom letzten Lauf nicht lesbar: {}", e.getMessage());
        }
        clearOnline();
        if (recovered > 0) {
            UnitedRailsStats.LOG.info("{} Sitzungen vom letzten Lauf nachgetragen (Server war nicht sauber beendet).", recovered);
        }
    }

    private void append(JsonObject line, Instant end) {
        String day = end.atZone(ZoneOffset.UTC).toLocalDate().toString();
        Path file = directory.resolve("sessions-" + day + ".jsonl");
        try {
            Files.createDirectories(directory);
            Files.writeString(file, line + "\n", StandardCharsets.UTF_8,
                    StandardOpenOption.CREATE, StandardOpenOption.APPEND);
        } catch (IOException e) {
            UnitedRailsStats.LOG.warn("Sitzung nicht geschrieben: {}", e.getMessage());
        }
    }

    private static JsonObject toJson(PlayerSession.Snapshot s) {
        JsonObject o = new JsonObject();
        o.addProperty("v", FORMAT_VERSION);
        o.addProperty("uuid", s.session().uuid.toString());
        o.addProperty("name", s.session().name);
        o.addProperty("start", iso(s.session().start));
        o.addProperty("end", iso(s.end()));
        o.addProperty("active_s", s.active().total / 1000);
        o.addProperty("afk_s", s.afk().total / 1000);
        o.addProperty("ride_active_s", s.active().riding / 1000);
        o.addProperty("ride_afk_s", s.afk().riding / 1000);
        return o;
    }

    private static String iso(Instant instant) {
        return instant.truncatedTo(ChronoUnit.SECONDS).toString();
    }
}
