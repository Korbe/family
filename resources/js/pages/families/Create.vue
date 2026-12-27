<script setup lang="ts">
import Field from '@/components/Field.vue';
import { Head, useForm, usePage } from '@inertiajs/vue3';

const form = useForm({ name: '' });
const canCreate = usePage().props.auth!.can_create_families;
</script>

<template>
    <Head :title="canCreate ? 'Neue Familie' : 'Noch keine Familie'" />
    <div v-if="!canCreate" class="mx-auto max-w-lg p-3 sm:p-6">
        <h1 class="px-1 text-2xl font-bold sm:text-3xl">Du bist gerade in keiner Familie</h1>
        <p class="mt-2 px-1 text-muted">Öffne den Einladungslink, den du bekommen hast, oder bitte deine Familie um einen neuen.</p>
    </div>
    <div v-else class="mx-auto max-w-lg p-3 sm:p-6">
        <h1 class="px-1 text-2xl font-bold sm:text-3xl">Neue Familie gründen</h1>
        <p class="mt-2 px-1 text-muted">Jede Familie hat ihren eigenen Feed, Kalender und ihre eigene Galerie. Du verwaltest sie und lädst die anderen danach ein.</p>
        <form class="card mt-5 space-y-5" @submit.prevent="form.post('/familien')">
            <Field v-model="form.name" label="Name der Familie" maxlength="80" required autofocus :error="form.errors.name" />
            <button type="submit" class="btn btn-primary w-full" :disabled="form.processing">Familie gründen</button>
        </form>
        <p class="mt-5 px-1 text-sm text-muted">Du willst zu einer bestehenden Familie? Dann öffne den Einladungslink, den du bekommen hast.</p>
    </div>
</template>
