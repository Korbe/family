<script setup lang="ts">
import Field from '@/components/Field.vue';
import PlainLayout from '@/layouts/PlainLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';

defineOptions({ layout: PlainLayout });
const props = defineProps<{ invited_to: string | null; email: string | null; open: boolean }>();
const form = useForm({ first_name: '', last_name: '', email: props.email ?? '' });
</script>

<template>
    <Head title="Konto anlegen" />
    <template v-if="open">
        <h1 class="text-3xl font-bold">{{ invited_to ? `Bei ${invited_to} mitmachen` : 'Konto anlegen' }}</h1>
        <p class="mt-2 text-muted">Ein Konto reicht für alle deine Familien.</p>
        <form class="mt-6 space-y-5" @submit.prevent="form.post('/register')">
            <Field v-model="form.first_name" label="Vorname" autocomplete="given-name" required autofocus :error="form.errors.first_name" />
            <Field v-model="form.last_name" label="Nachname" autocomplete="family-name" required :error="form.errors.last_name" />
            <Field v-model="form.email" label="E-Mail" type="email" autocomplete="email" required :error="form.errors.email" />
            <button type="submit" class="btn btn-primary w-full" :disabled="form.processing">Weiter</button>
        </form>
    </template>
    <template v-else>
        <h1 class="text-3xl font-bold">Du brauchst eine Einladung</h1>
        <p class="mt-3 text-muted">Neue Konten gibt es nur über einen Einladungslink. Bitte jemanden aus deiner Familie darum.</p>
    </template>
    <p class="mt-5">Schon dabei? <Link href="/login" class="inline-flex min-h-11 items-center font-semibold hover:underline">Anmelden</Link></p>
</template>
