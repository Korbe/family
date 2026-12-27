<script setup lang="ts">
import Field from '@/components/Field.vue';
import PlainLayout from '@/layouts/PlainLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';

defineOptions({ layout: PlainLayout });
const props = defineProps<{ token: string; email: string | null }>();
const form = useForm({ token: props.token, email: props.email ?? '', password: '', password_confirmation: '' });
</script>

<template>
    <Head title="Neues Passwort" />
    <h1 class="text-3xl font-bold">Neues Passwort setzen</h1>
    <form class="mt-6 space-y-5" @submit.prevent="form.post('/reset-password')">
        <Field v-model="form.email" label="E-Mail" type="email" autocomplete="username" required :error="form.errors.email" />
        <Field v-model="form.password" label="Neues Passwort" type="password" autocomplete="new-password" required autofocus hint="Mindestens 8 Zeichen" :error="form.errors.password" />
        <Field v-model="form.password_confirmation" label="Passwort wiederholen" type="password" autocomplete="new-password" required />
        <button type="submit" class="btn btn-primary w-full" :disabled="form.processing">Passwort speichern</button>
    </form>
</template>
