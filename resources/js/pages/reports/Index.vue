<script setup lang="ts">
import { dayKey, relativeDay } from '@/lib/dates';
import { REPORT_STATUS, REPORT_TYPE } from '@/lib/reports';
import type { Report } from '@/types';
import { Head, Link, router } from '@inertiajs/vue3';
import { Bug, Lightbulb, MessageCircle } from '@lucide/vue';
import { ref } from 'vue';

defineProps<{
    reports: (Report & { author: string; reply: 'chat' | 'mail' | null; email: string | null; page: string | null; device: string | null })[];
    closed: boolean;
    counts: { active: number; closed: number };
    previous: string | null;
    next: string | null;
}>();
const confirming = ref<number | null>(null);
const keep = { preserveScroll: true, preserveState: true };
const tab = 'flex min-h-11 items-center rounded-full px-4 font-semibold text-muted hover:bg-surface aria-[current]:bg-surface aria-[current]:text-ink';
</script>

<template>
    <Head title="Meldungen" />
    <div class="mx-auto max-w-3xl p-3 sm:p-6">
        <div class="mb-3 flex flex-wrap items-center justify-between gap-3 px-1">
            <h1 class="text-2xl font-bold sm:text-3xl">Meldungen</h1>
            <Link href="/meldungen" class="btn btn-quiet">Selbst etwas melden</Link>
        </div>
        <nav class="mb-4 flex gap-1" aria-label="Meldungen filtern">
            <Link href="/meldungen/eingang" :class="tab" :aria-current="closed ? undefined : 'page'">Offen ({{ counts.active }})</Link>
            <Link href="/meldungen/eingang?erledigt=1" :class="tab" :aria-current="closed ? 'page' : undefined">Abgeschlossen ({{ counts.closed }})</Link>
        </nav>

        <p v-if="!reports.length" class="py-16 text-center text-muted">{{ closed ? 'Noch nichts abgeschlossen.' : 'Alles erledigt, gerade ist nichts offen.' }}</p>
        <ul class="space-y-3">
            <li v-for="report in reports" :key="report.id" class="card">
                <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                    <component :is="report.type === 'bug' ? Bug : Lightbulb" class="size-5" :class="report.type === 'bug' ? 'text-danger' : 'text-accent'" aria-hidden="true" />
                    <span class="font-semibold">{{ REPORT_TYPE[report.type] }} von {{ report.author }}</span>
                    <span class="text-sm text-muted">{{ relativeDay(dayKey(new Date(report.created_at))) }}</span>
                </div>
                <p class="mt-2 break-words whitespace-pre-wrap">{{ report.body }}</p>
                <dl v-if="report.type === 'bug'" class="mt-3 space-y-1 text-sm text-muted">
                    <div v-if="report.page"><dt class="inline font-semibold">Seite: </dt><dd class="inline break-all">{{ report.page }}</dd></div>
                    <div v-if="report.device"><dt class="inline font-semibold">Gerät: </dt><dd class="inline break-words">{{ report.device }}</dd></div>
                </dl>
                <div class="mt-4 flex flex-wrap items-center gap-2">
                    <select
                        class="field w-auto"
                        :aria-label="`Status der Meldung von ${report.author}`"
                        :value="report.status"
                        @change="router.put(`/meldungen/${report.id}`, { status: ($event.target as HTMLSelectElement).value }, keep)"
                    >
                        <option v-for="(label, value) in REPORT_STATUS" :key="value" :value="value">{{ label }}</option>
                    </select>
                    <button v-if="report.reply === 'chat'" type="button" class="btn btn-quiet" @click="router.post(`/meldungen/${report.id}/antwort`)"><MessageCircle class="size-5" aria-hidden="true" /> Im Chat antworten</button>
                    <!-- Ohne gemeinsame Familie gibt es keinen privaten Chat. -->
                    <a v-else-if="report.reply === 'mail'" :href="`mailto:${report.email}`" class="btn btn-quiet">Per E-Mail antworten</a>
                    <button type="button" class="min-h-11 px-2 font-semibold text-danger hover:underline" @click="confirming === report.id ? router.delete(`/meldungen/${report.id}`, keep) : (confirming = report.id)">
                        {{ confirming === report.id ? 'Wirklich löschen' : 'Löschen' }}
                    </button>
                </div>
            </li>
        </ul>
        <div v-if="previous || next" class="mt-6 flex justify-center gap-3">
            <Link v-if="previous" :href="previous" class="btn btn-quiet">Neuere</Link>
            <Link v-if="next" :href="next" class="btn btn-quiet">Ältere</Link>
        </div>
    </div>
</template>
