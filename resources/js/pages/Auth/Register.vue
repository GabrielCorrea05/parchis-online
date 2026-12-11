<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import { useId } from 'vue';
import AppShell from '@/components/AppShell.vue';

const usernameId = useId();
const emailId = useId();
const passwordId = useId();
const confirmationId = useId();
const usernameErrorId = useId();
const emailErrorId = useId();
const passwordErrorId = useId();
const confirmationErrorId = useId();

const form = useForm({
    username: '',
    email: '',
    password: '',
    password_confirmation: '',
});

const submit = () => {
    form.post('/register', {
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
};
</script>

<template>
    <AppShell
        eyebrow="Tu cuenta"
        title="Crear una cuenta"
        subtitle="Elige un nombre de usuario, tu correo y una contraseña. El registro es opcional: también puedes jugar como invitado sin crear nada."
    >
        <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,22rem)]">
            <section class="surface-panel p-6 sm:p-8">
                <form class="grid gap-5" novalidate @submit.prevent="submit">
                    <div>
                        <label :for="usernameId" class="label"
                            >Nombre de usuario</label
                        >
                        <input
                            :id="usernameId"
                            v-model="form.username"
                            type="text"
                            autocomplete="username"
                            minlength="3"
                            maxlength="20"
                            placeholder="ana_92"
                            class="field"
                            aria-required="true"
                            :aria-invalid="Boolean(form.errors.username)"
                            :aria-describedby="
                                form.errors.username
                                    ? usernameErrorId
                                    : undefined
                            "
                            v-focus
                        />
                        <p
                            v-if="form.errors.username"
                            :id="usernameErrorId"
                            class="error-text"
                            role="alert"
                        >
                            {{ form.errors.username }}
                        </p>
                        <p v-else class="hint mt-2">
                            De 3 a 20 caracteres: letras minúsculas, números y
                            guiones bajos.
                        </p>
                    </div>

                    <div>
                        <label :for="emailId" class="label"
                            >Correo electrónico</label
                        >
                        <input
                            :id="emailId"
                            v-model="form.email"
                            type="email"
                            autocomplete="email"
                            placeholder="ana@ejemplo.com"
                            class="field"
                            aria-required="true"
                            :aria-invalid="Boolean(form.errors.email)"
                            :aria-describedby="
                                form.errors.email ? emailErrorId : undefined
                            "
                        />
                        <p
                            v-if="form.errors.email"
                            :id="emailErrorId"
                            class="error-text"
                            role="alert"
                        >
                            {{ form.errors.email }}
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
                            autocomplete="new-password"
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
                        <p v-else class="hint mt-2">
                            Mínimo 8 caracteres. Se guarda de forma segura con
                            hash, nunca en texto plano.
                        </p>
                    </div>

                    <div>
                        <label :for="confirmationId" class="label"
                            >Confirmar contraseña</label
                        >
                        <input
                            :id="confirmationId"
                            v-model="form.password_confirmation"
                            type="password"
                            autocomplete="new-password"
                            class="field"
                            aria-required="true"
                            :aria-invalid="
                                Boolean(form.errors.password_confirmation)
                            "
                            :aria-describedby="
                                form.errors.password_confirmation
                                    ? confirmationErrorId
                                    : undefined
                            "
                        />
                        <p
                            v-if="form.errors.password_confirmation"
                            :id="confirmationErrorId"
                            class="error-text"
                            role="alert"
                        >
                            {{ form.errors.password_confirmation }}
                        </p>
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
                                ? 'Creando cuenta…'
                                : 'Crear cuenta gratis'
                        }}
                    </button>
                </form>

                <div
                    class="mt-6 grid gap-2 border-t border-[var(--c-line)] pt-5 text-sm"
                >
                    <p class="text-[var(--c-muted)]">
                        ¿Ya tienes cuenta?
                        <Link
                            href="/login"
                            class="font-bold text-[var(--c-accent)] hover:underline"
                        >
                            Iniciar sesión
                        </Link>
                    </p>
                    <p class="text-[var(--c-muted)]">
                        ¿Prefieres no registrarte?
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
                    Qué ganas con una cuenta
                </h2>
                <ul class="mt-4 grid gap-3 text-sm text-[var(--c-muted)]">
                    <li class="flex gap-2">
                        <span aria-hidden="true">★</span>
                        Perfil con tu nombre de usuario y correo.
                    </li>
                    <li class="flex gap-2">
                        <span aria-hidden="true">★</span>
                        Partidas jugadas y victorias actualizadas al terminar.
                    </li>
                    <li class="flex gap-2">
                        <span aria-hidden="true">★</span>
                        Historial de tus partidas, en cualquier dispositivo.
                    </li>
                </ul>
                <p class="hint mt-4">
                    Ninguna modalidad de juego queda bloqueada si decides no
                    registrarte.
                </p>
            </aside>
        </div>
    </AppShell>
</template>
