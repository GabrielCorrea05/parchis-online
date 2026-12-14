<script setup lang="ts">
import { computed } from 'vue';
import PlayerBadge from '@/components/PlayerBadge.vue';
import { playerLabel } from '@/lib/playerStyle';
import type { RoomPlayer } from '@/types';

const props = withDefaults(
    defineProps<{
        player?: RoomPlayer | null;
        isYou?: boolean;
        thinking?: boolean;
        finished?: boolean;
    }>(),
    {
        player: null,
        isYou: false,
        thinking: false,
        finished: false,
    },
);

const message = computed(() => {
    if (props.finished) {
        return 'Partida terminada';
    }
    if (props.isYou) {
        return '¡ES TU TURNO!';
    }
    if (props.player) {
        return `Turno de ${props.player.nickname}`;
    }

    return 'Esperando el siguiente turno…';
});

const detail = computed(() => {
    if (props.finished) {
        return 'Consulta la clasificación final.';
    }
    if (props.isYou) {
        return 'Tira el dado y elige una ficha para mover.';
    }
    if (props.thinking) {
        return 'El bot está pensando su jugada';
    }
    if (props.player) {
        return 'Espera a que termine su jugada.';
    }

    return '';
});
</script>

<template>
    <div
        class="turn-indicator"
        :class="{
            'turn-indicator--you': isYou && !finished,
            'turn-indicator--bot': thinking && !finished,
            'turn-indicator--finished': finished,
        }"
        role="status"
        aria-live="polite"
        aria-atomic="true"
    >
        <PlayerBadge
            v-if="player && !finished"
            :color="player.color"
            :label="playerLabel(player.color)"
            :size="28"
        />

        <div class="min-w-0 flex-1">
            <p class="turn-indicator-title">{{ message }}</p>
            <p v-if="detail" class="turn-indicator-detail">
                {{ detail }}
                <span
                    v-if="thinking && !finished"
                    class="thinking-dots"
                    aria-hidden="true"
                >
                    <span>.</span><span>.</span><span>.</span>
                </span>
            </p>
        </div>

        <span
            v-if="isYou && !finished"
            class="turn-indicator-live"
            aria-hidden="true"
        >
            Tú
        </span>
    </div>
</template>
