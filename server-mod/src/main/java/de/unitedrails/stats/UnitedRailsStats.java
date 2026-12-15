package de.unitedrails.stats;

import net.neoforged.api.distmarker.Dist;
import net.neoforged.bus.api.IEventBus;
import net.neoforged.fml.ModContainer;
import net.neoforged.fml.common.Mod;
import net.neoforged.fml.config.ModConfig;
import net.neoforged.neoforge.common.NeoForge;
import org.slf4j.Logger;
import org.slf4j.LoggerFactory;

/**
 * Server-Mod für die Spielerstatistik von United Rails.
 *
 * Misst je Sitzung, wie lange ein Spieler aktiv war, wie lange AFK und wie lange
 * er dabei sitzend mitgefahren ist. Die Werte landen als JSON-Zeilen im Ordner
 * {@code unitedrails-stats/} neben dem Weltordner. Die Webseite holt sie dort über
 * die Panel-API ab. Die Mod öffnet keinen Port und speichert keine IP-Adressen.
 */
@Mod(value = UnitedRailsStats.MOD_ID, dist = Dist.DEDICATED_SERVER)
public final class UnitedRailsStats {
    public static final String MOD_ID = "unitedrails_stats";
    public static final Logger LOG = LoggerFactory.getLogger("UnitedRailsStats");

    public UnitedRailsStats(IEventBus modBus, ModContainer container) {
        container.registerConfig(ModConfig.Type.SERVER, StatsConfig.SPEC);
        NeoForge.EVENT_BUS.register(new SessionTracker());
    }
}
