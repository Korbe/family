<script setup lang="ts">
import ChatThread from '@/components/ChatThread.vue';
import { eventStart, eventTime, relativeDay } from '@/lib/dates';
import { usePush } from '@/lib/push';
import type { CalendarEvent, Timeline } from '@/types';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { Bell, CalendarDays, X } from '@lucide/vue';
import { computed, ref } from 'vue';

defineProps<{ timeline: Timeline; upcoming: CalendarEvent[] }>();

const page = usePage();
const base = computed(() => `/familie/${page.props.family!.id}`);

const DISMISSED = 'push-hinweis-geschlossen';
const { state, enable } = usePush();
const dismissed = ref(localStorage.getItem(DISMISSED) === '1');
function dismiss() {
    dismissed.value = true;
    localStorage.setItem(DISMISSED, '1');
}
</script>

<template>
    <Head title="Feed" />
    <h1 class="sr-only">Feed von {{ page.props.family!.name }}</h1>
    <ChatThread :base="`${base}/feed`" :timeline="timeline" :me-id="page.props.auth!.id" feed placeholder="Nachricht an alle">
        <template #top>
            <div v-if="upcoming.length" class="flex gap-2 overflow-x-auto border-b border-line bg-surface px-3 py-2 text-sm">
                <Link v-for="event in upcoming" :key="event.id" :href="`${base}/kalender?monat=${eventStart(event).slice(0, 7)}`" class="flex min-h-9 shrink-0 items-center gap-2 rounded-full bg-canvas px-3 hover:underline">
                    <CalendarDays class="size-4 text-accent" aria-hidden="true" />
                    <span class="font-semibold">{{ event.title }}</span>
                    <span class="text-muted">{{ relativeDay(eventStart(event)) }}, {{ eventTime(event) }}</span>
                </Link>
            </div>
            <div v-if="state === 'off' && !dismissed" class="flex items-center gap-3 border-b border-line bg-surface py-1.5 pr-1 pl-4 text-sm">
                <Bell class="size-5 shrink-0 text-accent" aria-hidden="true" />
                <p class="mr-auto">Sofort erfahren, wenn jemand schreibt?</p>
                <button type="button" class="min-h-11 px-2 font-semibold text-accent hover:underline" @click="enable().catch(() => undefined)">Einschalten</button>
                <button type="button" class="flex size-11 items-center justify-center rounded-full hover:bg-canvas" aria-label="Hinweis schließen" @click="dismiss"><X class="size-4" aria-hidden="true" /></button>
            </div>
        </template>
        <template #empty>
            <div class="my-auto px-4 py-10 text-center">
                <p class="font-display text-2xl font-bold">Hier beginnt euer Gespräch</p>
                <p class="mt-2 text-muted">Schreib die erste Nachricht oder teile ein Foto.</p>
                <Link v-if="page.props.family!.is_admin" :href="`${base}/einstellungen`" class="btn btn-quiet mt-5">Familie einladen</Link>
            </div>
        </template>
    </ChatThread>
</template>
