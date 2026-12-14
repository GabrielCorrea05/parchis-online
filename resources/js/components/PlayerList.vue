<script setup lang="ts">
import PlayerBadge from '@/components/PlayerBadge.vue';
import { playerLabel } from '@/lib/playerStyle';
import type { DiceHistoryEntry, RoomPlayer } from '@/types';

const props = withDefaults(
    defineProps<{
        players: RoomPlayer[];
        hostId?: number | null;
        currentPlayerId?: number | null;
        youPlayerId?: number | null;
        thinkingPlayerId?: number | null;
        lastRolls?: Record<number, DiceHistoryEntry>;
        latestRollPlayerId?: number | null;
    }>(),
    {
        hostId: null,
        currentPlayerId: null,
        youPlayerId: null,
        thinkingPlayerId: null,
        lastRolls: () => ({}),
        latestRollPlayerId: null,
    },
);

function isActive(player: RoomPlayer): boolean {
    return player.id === props.currentPlayerId;
}

function rollFor(player: RoomPlayer): DiceHistoryEntry | null {
    return props.lastRolls[player.id] ?? null;
}

function rollValue(player: RoomPlayer): number | null {
    return rollFor(player)?.value ?? null;
}

function rollTurn(player: RoomPlayer): number {
    return rollFor(player)?.turn ?? 0;
}

function rollLabel(player: RoomPlayer): string {
    const roll = rollFor(player);

    return roll ? `Última tirada de ${player.nickname}: ${roll.value}` : '';
}
</script>

<template>
    <ul class="space-y-2">
        <li
            v-for="(player, index) in players"
            :key="player.id"
            class="player-row"
            :class="{
                'player-row--active': isActive(player),
                'player-row--you':
                    isActive(player) && player.id === youPlayerId,
                'player-row--thinking':
                    isActive(player) && player.id === thinkingPlayerId,
            }"
            :aria-current="isActive(player) ? 'true' : undefined"
        >
            <PlayerBadge
                :color="player.color"
                :label="playerLabel(player.color)"
                :size="26"
            />
            <div class="min-w-0 flex-1">
                <p class="truncate text-sm font-semibold text-[var(--c-ink)]">
                    {{ player.nickname }}
                    <span
                        v-if="isActive(player)"
                        class="player-turn-tag"
                        :class="{
                            'player-turn-tag--you': player.id === youPlayerId,
                        }"
                    >
                        {{ player.id === youPlayerId ? 'Tu turno' : 'Turno' }}
                    </span>
                    <span
                        v-if="player.id === hostId"
                        class="ml-1 text-[var(--c-accent)]"
                        title="Anfitrión"
                        aria-hidden="true"
                        >★</span
                    >
                    <span v-if="player.id === hostId" class="sr-only">
                        (anfitrión)</span
                    >
                    <span v-if="isActive(player)" class="sr-only">
                        Es su turno.
                    </span>
                </p>
                <p class="text-xs text-[var(--c-muted)]">
                    {{ playerLabel(player.color) }} · Puesto {{ index + 1 }}
                    <span
                        v-if="
                            isActive(player) && player.id === thinkingPlayerId
                        "
                        class="player-thinking"
                    >
                        · Pensando<span
                            class="thinking-dots"
                            aria-hidden="true"
                        >
                            <span>.</span><span>.</span><span>.</span></span
                        >
                    </span>
                </p>
            </div>
            <span class="flex items-center gap-2">
                <span
                    v-if="rollValue(player) !== null"
                    :key="rollTurn(player)"
                    class="dice-chip"
                    :class="{
                        'dice-chip--latest': player.id === latestRollPlayerId,
                    }"
                    :title="rollLabel(player)"
                >
                    <span aria-hidden="true">🎲</span>
                    <span aria-hidden="true">{{ rollValue(player) }}</span>
                    <span class="sr-only">{{ rollLabel(player) }}</span>
                </span>
                <span v-if="player.isBot" class="chip text-[10px]">Bot</span>
                <template v-else>
                    <span
                        class="status-dot"
                        :class="player.isConnected ? 'status-dot--online' : ''"
                        aria-hidden="true"
                    />
                    <span class="sr-only">{{
                        player.isConnected ? 'Conectado' : 'Desconectado'
                    }}</span>
                </template>
            </span>
        </li>
    </ul>
</template>
