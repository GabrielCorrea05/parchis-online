<script setup lang="ts">
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { computed, useId, watch } from 'vue';
import AppShell from '@/components/AppShell.vue';
import ColorPicker from '@/components/ColorPicker.vue';
import type { Auth, ColorOption, Flash } from '@/types';

const props = defineProps<{
    colors: ColorOption[];
    maxPlayers: number;
}>();

const page = usePage();
const currentUser = computed(
    () => (page.props.auth as Auth | undefined)?.user ?? null,
);
const flash = computed(
    () => (page.props.flash as Flash | undefined)?.status ?? '',
);

const nicknameId = useId();
const nicknameErrorId = useId();
const codeId = useId();
const codeErrorId = useId();
const createHintId = useId();
const specialTilesHintId = useId();

const PREF_KEY = 'parchis_guest_prefs';

type GuestPrefs = {
    nickname?: string;
    color?: string;
};

function savedPrefs(): GuestPrefs {
    try {
        return JSON.parse(
            window.sessionStorage.getItem(PREF_KEY) ?? '{}',
        ) as GuestPrefs;
    } catch {
        return {};
    }
}

const prefs = savedPrefs();
const initialColor =
    props.colors.some((color) => color.name === prefs.color) && prefs.color
        ? prefs.color
        : (props.colors[0]?.name ?? 'yellow');

const form = useForm({
    nickname: currentUser.value?.username ?? prefs.nickname ?? '',
    color: initialColor,
    code: '',
    specialTiles: true,
});

// Progreso temporal del invitado: apodo/color de la sesión, sin cuenta.
watch([() => form.nickname, () => form.color], ([nickname, color]) => {
    try {
        window.sessionStorage.setItem(
            PREF_KEY,
            JSON.stringify({ nickname, color }),
        );
    } catch {
        // sessionStorage puede estar bloqueado; no es crítico.
    }
});

const createRoom = () => form.post('/rooms');
const joinRoom = () =>
    form.post(`/rooms/${form.code.trim().toUpperCase()}/join`);
</script>

<template>
    <AppShell
        eyebrow="Juego de mesa en tu navegador"
        title="Parchís online"
        subtitle="Juega como invitado sin registrarte o crea una cuenta gratuita para conservar tus estadísticas, tu perfil y el historial entre dispositivos."
    >
        <div class="grid gap-6">
            <p v-if="flash" class="notice notice--success" role="status">
                {{ flash }}
            </p>

            <section
                v-if="currentUser"
                class="surface-panel flex flex-wrap items-center justify-between gap-4 p-6"
            >
                <div class="flex items-center gap-4">
                    <span
                        class="grid h-12 w-12 place-items-center rounded-full bg-[var(--c-accent-soft)] text-xl font-[var(--display-font)] font-extrabold text-[var(--c-accent)] uppercase"
                        aria-hidden="true"
                    >
                        {{ currentUser.username.charAt(0) }}
                    </span>
                    <div>
                        <p class="eyebrow mb-1">Sesión iniciada</p>
                        <p class="text-lg font-bold text-[var(--c-ink)]">
                            Hola, {{ currentUser.username }}
                        </p>
                        <p class="hint">
                            Tus partidas terminadas se guardarán en tu perfil.
                        </p>
                    </div>
                </div>
                <Link href="/perfil" class="btn btn-secondary">
                    Ver mi perfil
                </Link>
            </section>

            <section
                v-else
                aria-labelledby="opciones-cuenta"
                class="grid gap-4 sm:grid-cols-3"
            >
                <h2 id="opciones-cuenta" class="sr-only">
                    Elige cómo quieres jugar
                </h2>

                <article class="surface-card flex flex-col gap-3 p-5">
                    <span
                        class="grid h-11 w-11 place-items-center rounded-[var(--radius-md)] bg-[var(--c-accent-soft)] text-[var(--c-accent)]"
                        aria-hidden="true"
                    >
                        <svg
                            viewBox="0 0 24 24"
                            class="h-6 w-6"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="1.8"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                        >
                            <path d="M5 12h14M13 6l6 6-6 6" />
                        </svg>
                    </span>
                    <h3 class="text-lg font-bold text-[var(--c-ink)]">
                        Jugar como invitado
                    </h3>
                    <p class="hint flex-1">
                        Entra directamente, sin correo ni contraseña. Puedes
                        jugar con humanos y bots; las estadísticas del invitado
                        no quedarán vinculadas a una cuenta.
                    </p>
                    <a href="#invitado" class="btn btn-primary w-full">
                        Jugar ahora
                    </a>
                </article>

                <article class="surface-card flex flex-col gap-3 p-5">
                    <span
                        class="grid h-11 w-11 place-items-center rounded-[var(--radius-md)] bg-[var(--c-surface-2)] text-[var(--c-ink)]"
                        aria-hidden="true"
                    >
                        <svg
                            viewBox="0 0 24 24"
                            class="h-6 w-6"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="1.8"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                        >
                            <circle cx="12" cy="8" r="3.5" />
                            <path d="M5 20c.8-3.4 3.4-5 7-5s6.2 1.6 7 5" />
                        </svg>
                    </span>
                    <h3 class="text-lg font-bold text-[var(--c-ink)]">
                        Iniciar sesión
                    </h3>
                    <p class="hint flex-1">
                        Entra con tu correo o nombre de usuario. Mantendremos la
                        sesión abierta y recuperarás tu perfil y tus
                        estadísticas.
                    </p>
                    <Link href="/login" class="btn btn-secondary w-full">
                        Entrar en mi cuenta
                    </Link>
                </article>

                <article class="surface-card flex flex-col gap-3 p-5">
                    <span
                        class="grid h-11 w-11 place-items-center rounded-[var(--radius-md)] bg-[var(--c-surface-2)] text-[var(--c-ink)]"
                        aria-hidden="true"
                    >
                        <svg
                            viewBox="0 0 24 24"
                            class="h-6 w-6"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="1.8"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                        >
                            <path d="M12 5v14M5 12h14" />
                        </svg>
                    </span>
                    <h3 class="text-lg font-bold text-[var(--c-ink)]">
                        Crear cuenta
                    </h3>
                    <p class="hint flex-1">
                        Elige nombre de usuario, correo y contraseña. Tus
                        partidas jugadas, victorias e historial se conservarán
                        entre sesiones.
                    </p>
                    <Link href="/register" class="btn btn-primary w-full">
                        Crear mi cuenta
                    </Link>
                </article>
            </section>

            <section
                id="invitado"
                class="surface-panel mx-auto w-full max-w-2xl scroll-mt-24 p-6 sm:p-8"
                :aria-labelledby="
                    currentUser ? 'crear-sala' : 'invitado-titulo'
                "
            >
                <h2
                    :id="currentUser ? 'crear-sala' : 'invitado-titulo'"
                    class="text-xl font-extrabold text-[var(--c-ink)]"
                >
                    {{ currentUser ? 'Crear una sala' : 'Jugar como invitado' }}
                </h2>
                <p class="hint mt-2 mb-6">
                    {{
                        currentUser
                            ? 'La partida quedará vinculada a tu cuenta y contará en tu perfil cuando termine.'
                            : 'Sin registro ni contraseña. Las estadísticas del invitado no están vinculadas a una cuenta.'
                    }}
                </p>

                <div class="grid gap-6">
                    <form
                        class="grid gap-6"
                        novalidate
                        @submit.prevent="createRoom"
                    >
                        <div>
                            <label :for="nicknameId" class="label">Apodo</label>
                            <input
                                :id="nicknameId"
                                v-model="form.nickname"
                                type="text"
                                maxlength="24"
                                autocomplete="nickname"
                                placeholder="Cómo quieres que te vean"
                                class="field"
                                aria-required="true"
                                :aria-invalid="Boolean(form.errors.nickname)"
                                :aria-describedby="
                                    form.errors.nickname
                                        ? nicknameErrorId
                                        : createHintId
                                "
                            />
                            <p
                                v-if="form.errors.nickname"
                                :id="nicknameErrorId"
                                class="error-text"
                                role="alert"
                            >
                                {{ form.errors.nickname }}
                            </p>
                            <p v-else :id="createHintId" class="hint mt-2">
                                Escribe tu apodo y pulsa Intro para crear la
                                sala.
                            </p>
                        </div>

                        <ColorPicker
                            v-model="form.color"
                            :colors="colors"
                            :error="form.errors.color"
                        />

                        <div
                            class="rounded-[var(--radius-md)] border border-[var(--c-line)] bg-[var(--c-surface-2)] p-4"
                        >
                            <label
                                class="flex cursor-pointer items-start gap-3"
                            >
                                <input
                                    v-model="form.specialTiles"
                                    type="checkbox"
                                    class="mt-1 h-4 w-4 accent-[var(--c-accent)]"
                                    :aria-describedby="specialTilesHintId"
                                />
                                <span>
                                    <span
                                        class="block text-sm font-bold text-[var(--c-ink)]"
                                    >
                                        Casillas especiales
                                    </span>
                                    <span
                                        :id="specialTilesHintId"
                                        class="hint mt-1 block"
                                    >
                                        Reparte al azar casillas de estrella,
                                        sorpresa, turbo, trampa, escudo y
                                        ataque. Cada partida tiene un reparto
                                        distinto y puedes desactivarlas para
                                        jugar al parchís clásico.
                                    </span>
                                </span>
                            </label>
                        </div>

                        <button
                            type="submit"
                            class="btn btn-primary w-full"
                            :disabled="form.processing"
                        >
                            <span
                                v-if="form.processing"
                                class="spinner"
                                aria-hidden="true"
                            />
                            {{
                                form.processing
                                    ? 'Creando…'
                                    : currentUser
                                      ? 'Crear sala · ser host'
                                      : 'Crear sala como invitado'
                            }}
                        </button>
                    </form>

                    <form
                        class="grid gap-3 border-t border-[var(--c-line)] pt-6"
                        novalidate
                        @submit.prevent="joinRoom"
                    >
                        <label :for="codeId" class="label"
                            >¿Tienes un código? Únete a una sala</label
                        >
                        <div class="flex gap-2">
                            <input
                                :id="codeId"
                                v-model="form.code"
                                type="text"
                                maxlength="4"
                                inputmode="text"
                                autocomplete="off"
                                placeholder="ABCD"
                                class="field min-w-0 text-center font-bold tracking-[0.25em] uppercase"
                                aria-required="true"
                                :aria-invalid="Boolean(form.errors.code)"
                                :aria-describedby="
                                    form.errors.code ? codeErrorId : undefined
                                "
                                @input="form.code = form.code.toUpperCase()"
                            />
                            <button
                                type="submit"
                                class="btn btn-secondary shrink-0"
                                :disabled="
                                    form.processing ||
                                    form.code.trim().length !== 4
                                "
                            >
                                Unirse
                            </button>
                        </div>
                        <p
                            v-if="form.errors.code"
                            :id="codeErrorId"
                            class="error-text"
                            role="alert"
                        >
                            {{ form.errors.code }}
                        </p>
                        <p class="hint">
                            Usa el mismo apodo y color/forma de arriba.
                        </p>
                    </form>
                </div>

                <footer
                    class="mt-8 flex flex-wrap items-center justify-center gap-2 border-t border-[var(--c-line)] pt-5"
                >
                    <span class="chip">Hasta {{ maxPlayers }} jugadores</span>
                    <span class="chip">Registro opcional</span>
                    <span class="chip">Turnos en tiempo real</span>
                    <span class="chip">Bots completan los asientos</span>
                </footer>
            </section>
        </div>
    </AppShell>
</template>
