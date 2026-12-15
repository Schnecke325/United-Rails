package de.unitedrails.stats;

import java.util.ArrayList;
import java.util.List;
import java.util.Map;
import java.util.UUID;
import java.util.concurrent.ConcurrentHashMap;
import net.minecraft.server.MinecraftServer;
import net.minecraft.server.level.ServerPlayer;
import net.minecraft.world.entity.Entity;
import net.neoforged.bus.api.SubscribeEvent;
import net.neoforged.neoforge.event.CommandEvent;
import net.neoforged.neoforge.event.ServerChatEvent;
import net.neoforged.neoforge.event.entity.player.AttackEntityEvent;
import net.neoforged.neoforge.event.entity.player.PlayerEvent;
import net.neoforged.neoforge.event.entity.player.PlayerInteractEvent;
import net.neoforged.neoforge.event.level.BlockEvent;
import net.neoforged.neoforge.event.server.ServerStartedEvent;
import net.neoforged.neoforge.event.server.ServerStoppingEvent;
import net.neoforged.neoforge.event.tick.ServerTickEvent;

/**
 * Verfolgt die Sitzungen aller Spieler.
 *
 * Als Aktivität zählt: Laufen, Umsehen, Chat, Befehle, Blöcke abbauen oder setzen,
 * Rechts- und Linksklicks, Angriffe. Wer sitzend mitfährt (Zug, Lore, Pferd), bewegt
 * sich ohne eigenes Zutun und wird beim Drehen des Zugs mitgedreht. Darum zählen
 * dort nur Hoch- und Runterschauen, Steuertasten und Aktionen.
 */
final class SessionTracker {
    private static final int SAMPLE_TICKS = 20;
    private static final long ONLINE_WRITE_MILLIS = 60_000;
    private static final double MOVE_SQUARED = 0.01;
    private static final float TURN_DEGREES = 0.5f;

    private final Map<UUID, PlayerSession> sessions = new ConcurrentHashMap<>();
    private final StatsWriter writer = new StatsWriter();
    private int tick;
    private long lastOnlineWrite;

    @SubscribeEvent
    public void onServerStarted(ServerStartedEvent event) {
        writer.recoverAfterCrash();
    }

    @SubscribeEvent
    public void onServerStopping(ServerStoppingEvent event) {
        long now = System.currentTimeMillis();
        for (ServerPlayer player : event.getServer().getPlayerList().getPlayers()) {
            finish(player, now, "stop");
        }
        for (PlayerSession s : List.copyOf(sessions.values())) {
            writer.appendFinished(s.snapshot(now, false, StatsConfig.afkThresholdMillis()), "stop");
        }
        sessions.clear();
        writer.clearOnline();
    }

    @SubscribeEvent
    public void onLogin(PlayerEvent.PlayerLoggedInEvent event) {
        if (event.getEntity() instanceof ServerPlayer player) {
            long now = System.currentTimeMillis();
            PlayerSession s = new PlayerSession(player.getUUID(), player.getGameProfile().getName(), now);
            remember(s, player);
            sessions.put(player.getUUID(), s);
        }
    }

    @SubscribeEvent
    public void onLogout(PlayerEvent.PlayerLoggedOutEvent event) {
        if (event.getEntity() instanceof ServerPlayer player) {
            finish(player, System.currentTimeMillis(), "logout");
        }
    }

    @SubscribeEvent
    public void onServerTick(ServerTickEvent.Post event) {
        if (++tick < SAMPLE_TICKS) {
            return;
        }
        tick = 0;
        MinecraftServer server = event.getServer();
        long now = System.currentTimeMillis();
        long threshold = StatsConfig.afkThresholdMillis();

        for (ServerPlayer player : server.getPlayerList().getPlayers()) {
            PlayerSession s = sessions.get(player.getUUID());
            if (s == null) {
                continue;
            }
            if (didSomething(s, player)) {
                s.markActive(now);
            }
            remember(s, player);
            s.sample(now, player.isPassenger(), threshold);
        }

        if (now - lastOnlineWrite >= ONLINE_WRITE_MILLIS) {
            lastOnlineWrite = now;
            List<PlayerSession.Snapshot> open = new ArrayList<>();
            for (ServerPlayer player : server.getPlayerList().getPlayers()) {
                PlayerSession s = sessions.get(player.getUUID());
                if (s != null) {
                    open.add(s.snapshot(now, player.isPassenger(), threshold));
                }
            }
            writer.writeOnline(open);
        }
    }

    // Aktionen, die immer als aktiv zählen.

    @SubscribeEvent
    public void onChat(ServerChatEvent event) {
        active(event.getPlayer());
    }

    @SubscribeEvent
    public void onCommand(CommandEvent event) {
        active(event.getParseResults().getContext().getSource().getEntity());
    }

    @SubscribeEvent
    public void onRightClickBlock(PlayerInteractEvent.RightClickBlock event) {
        active(event.getEntity());
    }

    @SubscribeEvent
    public void onRightClickItem(PlayerInteractEvent.RightClickItem event) {
        active(event.getEntity());
    }

    @SubscribeEvent
    public void onLeftClickBlock(PlayerInteractEvent.LeftClickBlock event) {
        active(event.getEntity());
    }

    @SubscribeEvent
    public void onEntityInteract(PlayerInteractEvent.EntityInteract event) {
        active(event.getEntity());
    }

    @SubscribeEvent
    public void onAttack(AttackEntityEvent event) {
        active(event.getEntity());
    }

    @SubscribeEvent
    public void onBreak(BlockEvent.BreakEvent event) {
        active(event.getPlayer());
    }

    @SubscribeEvent
    public void onPlace(BlockEvent.EntityPlaceEvent event) {
        active(event.getEntity());
    }

    private void active(Entity entity) {
        if (entity instanceof ServerPlayer player) {
            PlayerSession s = sessions.get(player.getUUID());
            if (s != null) {
                s.markActive(System.currentTimeMillis());
            }
        }
    }

    private void finish(ServerPlayer player, long now, String reason) {
        PlayerSession s = sessions.remove(player.getUUID());
        if (s != null) {
            writer.appendFinished(s.snapshot(now, player.isPassenger(), StatsConfig.afkThresholdMillis()), reason);
        }
    }

    private static boolean didSomething(PlayerSession s, ServerPlayer p) {
        if (!s.hasPosition) {
            return false;
        }
        boolean lookedUpOrDown = Math.abs(p.getXRot() - s.xRot) > TURN_DEGREES;
        if (p.isPassenger()) {
            // Mitfahrer: Position und Blickrichtung ändert das Fahrzeug.
            return lookedUpOrDown || p.xxa != 0 || p.zza != 0;
        }
        double dx = p.getX() - s.x;
        double dy = p.getY() - s.y;
        double dz = p.getZ() - s.z;
        boolean moved = dx * dx + dy * dy + dz * dz > MOVE_SQUARED;
        boolean turned = Math.abs(p.getYRot() - s.yRot) > TURN_DEGREES;
        return moved || turned || lookedUpOrDown;
    }

    private static void remember(PlayerSession s, ServerPlayer p) {
        s.x = p.getX();
        s.y = p.getY();
        s.z = p.getZ();
        s.yRot = p.getYRot();
        s.xRot = p.getXRot();
        s.hasPosition = true;
    }
}
