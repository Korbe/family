<script setup lang="ts">
import Field from '@/components/Field.vue';
import PlainLayout from '@/layouts/PlainLayout.vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';

defineOptions({ layout: PlainLayout });
const page = usePage();
const form = useForm({ email: '' });
</script>

<template>
    <Head title="Passwort vergessen" />
    <h1 class="text-3xl font-bold">Passwort vergessen</h1>
    <p class="mt-2 text-muted">Wir schicken dir einen Link, mit dem du ein neues setzt.</p>
    <p v-if="page.props.flash.status || form.errors.email" class="mt-4 rounded-xl bg-surface px-4 py-3" role="status">{{ page.props.flash.status || form.errors.email }}</p>
    <form class="mt-6 space-y-5" @submit.prevent="form.post('/forgot-password')">
        <Field v-model="form.email" label="E-Mail" type="email" autocomplete="email" required autofocus />
        <button type="submit" class="btn btn-primary w-full" :disabled="form.processing">Link senden</button>
    </form>
    <Link href="/login" class="mt-5 inline-flex min-h-11 items-center font-semibold hover:underline">Zurück zur Anmeldung</Link>
</template>
