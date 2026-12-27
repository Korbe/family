<script setup lang="ts">
import Field from '@/components/Field.vue';
import { dayKey, relativeDay } from '@/lib/dates';
import { REPORT_STATUS, REPORT_TYPE } from '@/lib/reports';
import type { Report } from '@/types';
import { Head, useForm } from '@inertiajs/vue3';
import { Bug, Lightbulb, Send } from '@lucide/vue';

const props = defineProps<{ type: Report['type']; page: string | null; reports: Report[] }>();
const form = useForm({ type: props.type, body: '', page: props.page });
const types = [
    { value: 'wish' as const, label: 'Ich wünsche mir etwas', icon: Lightbulb },
    { value: 'bug' as const, label: 'Etwas geht nicht', icon: Bug },
];
</script>

<template>
    <Head title="Wünsche & Fehler" />
    <div class="mx-auto max-w-2xl space-y-4 p-3 sm:p-6">
        <h1 class="px-1 text-2xl font-bold sm:text-3xl">Wünsche & Fehler</h1>

        <form class="card space-y-4" @submit.prevent="form.post('/meldungen', { preserveScroll: true, onSuccess: () => form.reset('body') })">
            <fieldset>
                <legend class="mb-2 text-sm font-semibold">Worum geht es?</legend>
                <div class="grid gap-2 sm:grid-cols-2">
                    <label
                        v-for="entry in types"
                        :key="entry.value"
                        class="flex min-h-14 cursor-pointer items-center gap-3 rounded-2xl border-2 border-line px-4 font-semibold hover:bg-canvas has-checked:border-accent has-checked:bg-canvas has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-accent"
                    >
                        <input v-model="form.type" type="radio" name="type" :value="entry.value" class="sr-only" />
                        <component :is="entry.icon" class="size-5 shrink-0" :class="form.type === entry.value ? 'text-accent' : 'text-muted'" aria-hidden="true" />
                        {{ entry.label }}
                    </label>
                </div>
            </fieldset>
            <Field
                v-model="form.body"
                multiline
                maxlength="2000"
                required
                :label="form.type === 'bug' ? 'Was ist passiert, und was hast du davor gemacht?' : 'Was soll die App können?'"
                :error="form.errors.body"
            />
            <p class="text-sm text-muted">
                Das liest nur, wer die App betreibt, nicht deine Familie. Dein Name und deine E-Mail-Adresse werden mitgeschickt<template v-if="form.type === 'bug'">, dazu dein Browser und Gerät<template v-if="page"> und die Seite „{{ page }}“</template></template>.
                Eine Antwort bekommst du im privaten Chat.
            </p>
            <button type="submit" class="btn btn-primary" :disabled="form.processing"><Send class="size-5" aria-hidden="true" /> Abschicken</button>
        </form>

        <section v-if="reports.length" class="card">
            <h2 class="text-lg font-bold">Deine Meldungen</h2>
            <ul class="mt-2 divide-y divide-line">
                <li v-for="report in reports" :key="report.id" class="py-3">
                    <p class="flex flex-wrap items-center gap-x-2 text-sm text-muted">
                        {{ REPORT_TYPE[report.type] }}, {{ relativeDay(dayKey(new Date(report.created_at))) }}
                        <span class="ml-auto rounded-full bg-canvas px-2.5 py-0.5 font-semibold text-ink">{{ REPORT_STATUS[report.status] }}</span>
                    </p>
                    <p class="mt-1 break-words whitespace-pre-wrap">{{ report.body }}</p>
                </li>
            </ul>
        </section>
    </div>
</template>
