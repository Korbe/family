<script setup lang="ts">
import Avatar from '@/components/Avatar.vue';
import type { Person } from '@/types';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { Gift, Lightbulb, Settings, UserPlus } from '@lucide/vue';
import { computed } from 'vue';

defineProps<{ members: (Person & { is_admin: boolean })[] }>();
const page = usePage();
const base = computed(() => `/familie/${page.props.family!.id}`);
</script>

<template>
    <Head title="Mitglieder" />
    <div class="mx-auto max-w-3xl p-3 sm:p-6">
        <div class="mb-4 flex items-center justify-between gap-3 px-1">
            <h1 class="text-2xl font-bold sm:text-3xl">Mitglieder</h1>
            <Link v-if="page.props.family!.can_invite" :href="`${base}/einstellungen`" class="btn btn-primary"><UserPlus class="size-5" aria-hidden="true" /> Einladen</Link>
        </div>
        <ul class="card divide-y divide-line py-1">
            <li v-for="member in members" :key="member.id">
                <Link :href="`${base}/mitglieder/${member.id}`" class="group flex items-center gap-4 py-3">
                    <Avatar :person="member" :size="48" />
                    <span class="min-w-0 flex-1 truncate text-lg font-semibold group-hover:underline">{{ member.name }}</span>
                    <span v-if="member.is_admin" class="text-sm text-muted">Verwaltung</span>
                </Link>
            </li>
        </ul>
        <div class="mt-4 grid grid-cols-2 gap-3 md:hidden">
            <Link :href="`${base}/einstellungen`" class="btn btn-quiet"><Settings class="size-5" aria-hidden="true" /> Einstellungen</Link>
            <Link :href="`${base}/wichteln`" class="btn btn-quiet"><Gift class="size-5" aria-hidden="true" /> Wichteln</Link>
            <Link href="/meldungen" class="btn btn-quiet col-span-2"><Lightbulb class="size-5" aria-hidden="true" /> Wünsche & Fehler melden</Link>
        </div>
    </div>
</template>
