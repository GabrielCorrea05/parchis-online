<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import type { Auth } from '@/types';

const page = usePage();
const user = computed(
    () => (page.props.auth as Auth | undefined)?.user ?? null,
);
const initial = computed(() =>
    (user.value?.username ?? '?').charAt(0).toUpperCase(),
);

function logout(): void {
    router.post('/logout');
}
</script>

<template>
    <template v-if="user">
        <Link
            href="/perfil"
            class="btn btn-ghost"
            :aria-label="`Ver el perfil de ${user.username}`"
        >
            <span
                class="grid h-6 w-6 place-items-center rounded-full bg-[var(--c-accent-soft)] text-xs font-extrabold text-[var(--c-accent)]"
                aria-hidden="true"
            >
                {{ initial }}
            </span>
            <span class="hidden sm:inline">{{ user.username }}</span>
        </Link>
        <button
            type="button"
            class="btn btn-ghost"
            aria-label="Cerrar sesión"
            title="Cerrar sesión"
            @click="logout"
        >
            <svg
                viewBox="0 0 24 24"
                class="h-5 w-5"
                fill="none"
                stroke="currentColor"
                stroke-width="1.8"
                stroke-linecap="round"
                stroke-linejoin="round"
                aria-hidden="true"
            >
                <path d="M9 4H6a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h3" />
                <path d="m16 17 5-5-5-5M21 12H9" />
            </svg>
        </button>
    </template>

    <template v-else>
        <Link href="/login" class="btn btn-ghost">Entrar</Link>
        <Link href="/register" class="btn btn-secondary hidden sm:inline-flex">
            Crear cuenta
        </Link>
    </template>
</template>
