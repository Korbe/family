<script setup lang="ts">
import PlainLayout from '@/layouts/PlainLayout.vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';

defineOptions({ layout: PlainLayout });
defineProps<{ token: string; family_name: string | null; already_member: boolean }>();
const me = usePage().props.auth;
</script>

<template>
    <Head title="Einladung" />
    <template v-if="!family_name">
        <h1 class="text-3xl font-bold">Dieser Link gilt nicht mehr</h1>
        <p class="mt-3 text-muted">Einladungen gelten 14 Tage und nur einmal. Bitte lass dir einen neuen Link schicken.</p>
        <Link href="/" class="btn btn-primary mt-6">Zur App</Link>
    </template>
    <template v-else>
        <p class="font-semibold text-muted">Du bist eingeladen</p>
        <h1 class="mt-1 text-4xl font-bold break-words">{{ family_name }}</h1>
        <template v-if="already_member">
            <p class="mt-3 text-muted">Du bist hier schon Mitglied. Der Link bleibt für die eingeladene Person gültig.</p>
            <Link href="/" class="btn btn-primary mt-6">Zur App</Link>
        </template>
        <template v-else-if="me">
            <p class="mt-3 text-muted">Du trittst mit deinem Konto bei ({{ me.name }}). Deine anderen Familien erfahren davon nichts.</p>
            <button type="button" class="btn btn-primary mt-6 w-full" @click="router.post(`/einladung/${token}`)">Beitreten</button>
        </template>
        <div v-else class="mt-6 space-y-3">
            <Link href="/register" class="btn btn-primary w-full">Neues Konto anlegen</Link>
            <Link href="/login" class="btn btn-quiet w-full">Ich habe schon ein Konto</Link>
        </div>
    </template>
</template>
