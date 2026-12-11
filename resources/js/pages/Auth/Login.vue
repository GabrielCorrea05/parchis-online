<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import { useId } from 'vue';
import AppShell from '@/components/AppShell.vue';

const identifierId = useId();
const passwordId = useId();
const identifierErrorId = useId();
const passwordErrorId = useId();
const rememberId = useId();

const form = useForm({
    identifier: '',
    password: '',
    remember: true,
});

const submit = () => {
    form.post('/login', {
        onFinish: () => form.reset('password'),
    });
};
</script>

<template>
    <AppShell
        eyebrow="Tu cuenta"
        title="Iniciar sesión"
        subtitle="Entra con tu correo o nombre de usuario. Mantendremos la sesión iniciada para que recuperes tu perfil y tus estadísticas."
    >
        <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,22rem)]">
            <section class="surface-panel p-6 sm:p-8">
                <form class="grid gap-5" novalidate @submit.prevent="submit">
                    <div>
                        <label :for="identifierId" class="label"
                            >Correo o nombre de usuario</label
                        >
                        <input
                            :id="identifierId"
                            v-model="form.identifier"
                            type="text"
                            autocomplete="username"
                            placeholder="ana@ejemplo.com o ana"
                            class="field"
                            aria-required="true"
                            :aria-invalid="Boolean(form.errors.identifier)"
                            :aria-describedby="
                                form.errors.identifier
                                    ? identifierErrorId
                                    : undefined
                            "
                            v-focus
                        />
                        <p
                            v-if="form.errors.identifier"
                            :id="identifierErrorId"
                            class="error-text"
                            role="alert"
                        >
                            {{ form.errors.identifier }}
                        </p>
                    </div>

                    <div>
                        <label :for="passwordId" class="label"
                            >Contraseña</label
                        >
                        <input
                            :id="passwordId"
                            v-model="form.password"
                            type="password"
                            autocomplete="current-password"
                            class="field"
                            aria-required="true"
                            :aria-invalid="Boolean(form.errors.password)"
                            :aria-describedby="
                                form.errors.password
                                    ? passwordErrorId
                                    : undefined
                            "
                        />
                        <p
                            v-if="form.errors.password"
                            :id="passwordErrorId"
                            class="error-text"
                            role="alert"
                        >
                            {{ form.errors.password }}
                        </p>
                    </div>

                    <label
                        :for="rememberId"
                        class="flex cursor-pointer items-center gap-3 text-sm text-[var(--c-ink)]"
                    >
                        <input
                            :id="rememberId"
                            v-model="form.remember"
                            type="checkbox"
                            class="h-4 w-4 accent-[var(--c-accent)]"
                        />
                        Mantener la sesión iniciada en este dispositivo
                    </label>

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
                        {{ form.processing ? 'Entrando…' : 'Iniciar sesión' }}
                    </button>
                </form>

                <div
                    class="mt-6 grid gap-2 border-t border-[var(--c-line)] pt-5 text-sm"
                >
                    <p class="text-[var(--c-muted)]">
                        ¿Todavía no tienes cuenta?
                        <Link
                            href="/register"
                            class="font-bold text-[var(--c-accent)] hover:underline"
                        >
                            Crear una cuenta
                        </Link>
                    </p>
                    <p class="text-[var(--c-muted)]">
                        ¿Solo quieres jugar?
                        <Link
                            href="/"
                            class="font-bold text-[var(--c-accent)] hover:underline"
                        >
                            Jugar como invitado
                        </Link>
                    </p>
                </div>
            </section>

            <aside class="surface-card p-6">
                <h2 class="text-lg font-bold text-[var(--c-ink)]">
                    Tu cuenta es opcional
                </h2>
                <ul class="mt-4 grid gap-3 text-sm text-[var(--c-muted)]">
                    <li class="flex gap-2">
                        <span aria-hidden="true">✓</span>
                        Conserva partidas jugadas, victorias e historial.
                    </li>
                    <li class="flex gap-2">
                        <span aria-hidden="true">✓</span>
                        Recupera tu perfil desde cualquier dispositivo.
                    </li>
                    <li class="flex gap-2">
                        <span aria-hidden="true">✓</span>
                        Si no inicias sesión, puedes jugar igual con todas las
                        modalidades.
                    </li>
                </ul>
            </aside>
        </div>
    </AppShell>
</template>
