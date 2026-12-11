<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppShell from '@/components/AppShell.vue';
import PlayerBadge from '@/components/PlayerBadge.vue';
import { playerLabel } from '@/lib/playerStyle';
import type { ProfileHistoryEntry, ProfileStats, UserProfile } from '@/types';

const props = defineProps<{
    profile: UserProfile;
    stats: ProfileStats;
    history: ProfileHistoryEntry[];
}>();

const initial = computed(() => props.profile.username.charAt(0).toUpperCase());

const memberSince = computed(() => {
    if (!props.profile.memberSince) {
        return '—';
    }

    return new Intl.DateTimeFormat('es-ES', { dateStyle: 'long' }).format(
        new Date(props.profile.memberSince),
    );
});

function durationLabel(seconds = 0): string {
    const minutes = Math.floor(seconds / 60);
    const rest = seconds % 60;
    return `${minutes} min ${String(rest).padStart(2, '0')} s`;
}

function dateLabel(raw: string | null): string {
    if (!raw) {
        return '—';
    }

    return new Intl.DateTimeFormat('es-ES', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(raw));
}

function logout(): void {
    router.post('/logout');
}
</script>

<template>
    <AppShell
        eyebrow="Tu cuenta"
        title="Mi perfil"
        subtitle="Tus estadísticas se actualizan al terminar cada partida y se conservan entre sesiones y dispositivos."
    >
        <div class="grid gap-4">
            <section class="surface-panel overflow-hidden">
                <div
                    class="flex flex-wrap items-center justify-between gap-5 p-6 sm:p-8"
                >
                    <div class="flex items-center gap-4">
                        <span
                            class="grid h-16 w-16 place-items-center rounded-full bg-[var(--c-accent-soft)] text-3xl font-[var(--display-font)] font-extrabold text-[var(--c-accent)] uppercase"
                            aria-hidden="true"
                        >
                            {{ initial }}
                        </span>
                        <div>
                            <p class="eyebrow mb-1">Sesión iniciada</p>
                            <h2
                                class="text-2xl font-extrabold text-[var(--c-ink)]"
                            >
                                {{ profile.username }}
                            </h2>
                            <p class="hint">{{ profile.email }}</p>
                            <p class="hint">
                                Cuenta creada el {{ memberSince }}
                            </p>
                        </div>
                    </div>

                    <div class="flex flex-wrap gap-2">
                        <Link href="/" class="btn btn-primary">
                            Crear sala
                        </Link>
                        <button
                            type="button"
                            class="btn btn-secondary"
                            @click="logout"
                        >
                            Cerrar sesión
                        </button>
                    </div>
                </div>

                <div
                    class="stat-grid border-t border-[var(--c-line)] p-6 sm:p-8"
                >
                    <div class="stat">
                        <p class="stat-value">{{ stats.gamesPlayed }}</p>
                        <p class="stat-label">Partidas jugadas</p>
                    </div>
                    <div class="stat">
                        <p class="stat-value">{{ stats.gamesWon }}</p>
                        <p class="stat-label">Partidas ganadas</p>
                    </div>
                    <div class="stat">
                        <p class="stat-value">{{ stats.winRate }}%</p>
                        <p class="stat-label">Victorias</p>
                    </div>
                </div>
            </section>

            <div
                class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_minmax(0,20rem)]"
            >
                <section class="surface-card p-5 sm:p-6">
                    <div
                        class="mb-4 flex flex-wrap items-baseline justify-between gap-2"
                    >
                        <h2 class="text-lg font-bold text-[var(--c-ink)]">
                            Historial de partidas
                        </h2>
                        <span class="chip"
                            >{{ history.length }} terminadas</span
                        >
                    </div>

                    <div
                        v-if="history.length === 0"
                        class="rounded-[var(--radius-md)] border border-dashed border-[var(--c-line)] p-8 text-center"
                    >
                        <p class="font-bold text-[var(--c-ink)]">
                            Aún no has terminado ninguna partida.
                        </p>
                        <p class="hint mt-2">
                            Crea una sala y juega con humanos o bots. Al ganar o
                            terminar, aparecerá aquí.
                        </p>
                        <Link href="/" class="btn btn-primary mt-5">
                            Jugar mi primera partida
                        </Link>
                    </div>

                    <ol v-else class="grid gap-2">
                        <li v-for="entry in history" :key="entry.code">
                            <Link
                                :href="`/partidas/${entry.code}`"
                                class="rank-row transition hover:border-[var(--c-accent)]"
                                :class="{
                                    'rank-row--winner': entry.won,
                                }"
                            >
                                <PlayerBadge
                                    :color="entry.color"
                                    :label="playerLabel(entry.color)"
                                    :size="28"
                                />
                                <span class="min-w-0">
                                    <span
                                        class="block truncate font-bold text-[var(--c-ink)]"
                                    >
                                        Sala {{ entry.code }}
                                    </span>
                                    <span class="hint">
                                        {{ entry.playerCount }} jugadores ·
                                        {{
                                            durationLabel(entry.durationSeconds)
                                        }}
                                    </span>
                                </span>
                                <span class="text-right">
                                    <span
                                        class="block text-sm font-bold"
                                        :class="
                                            entry.won
                                                ? 'text-[var(--c-success-text)]'
                                                : 'text-[var(--c-muted)]'
                                        "
                                    >
                                        {{ entry.won ? 'Victoria' : 'Derrota' }}
                                    </span>
                                    <span class="hint">{{
                                        dateLabel(entry.finishedAt)
                                    }}</span>
                                </span>
                            </Link>
                        </li>
                    </ol>
                </section>

                <aside class="grid content-start gap-4">
                    <section class="surface-card p-5">
                        <h2 class="text-lg font-bold text-[var(--c-ink)]">
                            Modo invitado
                        </h2>
                        <p class="hint mt-2">
                            Cualquiera puede jugar sin cuenta. En ese caso, las
                            estadísticas son solo de la sesión y no se guardan
                            en ningún perfil.
                        </p>
                        <Link href="/" class="btn btn-secondary mt-4 w-full">
                            Jugar sin cuenta
                        </Link>
                    </section>

                    <section class="surface-card p-5">
                        <h2 class="text-lg font-bold text-[var(--c-ink)]">
                            Historial público
                        </h2>
                        <p class="hint mt-2">
                            Consulta las últimas partidas terminadas de
                            cualquier sala.
                        </p>
                        <Link
                            href="/partidas"
                            class="btn btn-secondary mt-4 w-full"
                        >
                            Ver historial público
                        </Link>
                    </section>
                </aside>
            </div>
        </div>
    </AppShell>
</template>
