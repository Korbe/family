<script setup lang="ts">
import Field from '@/components/Field.vue';
import PlainLayout from '@/layouts/PlainLayout.vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';

defineOptions({ layout: PlainLayout });
defineProps<{ invited_to: string | null; can_register: boolean }>();
const page = usePage();
const form = useForm({ email: '', password: '', remember: true });
</script>

<template>
    <Head title="Anmelden" />
    <h1 class="text-3xl font-bold">{{ invited_to ? `Anmelden und bei ${invited_to} mitmachen` : 'Schön, dass du da bist' }}</h1>
    <p v-if="page.props.flash.status" class="mt-3 rounded-xl bg-surface px-4 py-3" role="status">{{ page.props.flash.status }}</p>
    <form class="mt-6 space-y-5" @submit.prevent="form.post('/login', { onFinish: () => form.reset('password') })">
        <Field v-model="form.email" label="E-Mail" type="email" autocomplete="username" required autofocus :error="form.errors.email" />
        <Field v-model="form.password" label="Passwort" type="password" autocomplete="current-password" required :error="form.errors.password" />
        <label class="flex min-h-11 items-center gap-3"><input v-model="form.remember" type="checkbox" class="size-5 accent-accent" /> Angemeldet bleiben</label>
        <button type="submit" class="btn btn-primary w-full" :disabled="form.processing">Anmelden</button>
    </form>
    <div class="mt-5 flex flex-wrap justify-between gap-x-6">
        <Link v-if="can_register" href="/register" class="flex min-h-11 items-center font-semibold hover:underline">Konto anlegen</Link>
        <Link href="/forgot-password" class="flex min-h-11 items-center text-muted hover:underline">Passwort vergessen?</Link>
    </div>
</template>
