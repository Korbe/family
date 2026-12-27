<script setup lang="ts">
import type { Completion } from '@/types';
import { Check, ChevronRight } from '@lucide/vue';

defineProps<{ completion: Completion }>();
defineEmits<{ go: [key: string] }>();
</script>

<template>
    <section class="card">
        <div class="flex items-baseline justify-between gap-3">
            <h2 class="text-lg font-bold">Profil vervollständigen</h2>
            <span class="font-display text-2xl font-bold text-accent">{{ completion.percent }} %</span>
        </div>
        <div class="mt-3 h-2.5 overflow-hidden rounded-full bg-line" role="progressbar" aria-label="Profil vollständig" aria-valuemin="0" aria-valuemax="100" :aria-valuenow="completion.percent">
            <div class="h-full rounded-full bg-accent transition-[width] duration-500" :style="{ width: `${completion.percent}%` }" />
        </div>
        <ul class="mt-3">
            <li v-for="step in completion.steps" :key="step.key">
                <p v-if="step.done" class="flex min-h-11 items-center gap-3 text-muted">
                    <span class="flex size-6 shrink-0 items-center justify-center rounded-full bg-accent text-white"><Check class="size-4" aria-hidden="true" /></span>
                    {{ step.label }}<span class="sr-only"> (erledigt)</span>
                </p>
                <button v-else type="button" class="flex min-h-11 w-full items-center gap-3 rounded-xl text-left font-semibold hover:underline" @click="$emit('go', step.key)">
                    <span class="size-6 shrink-0 rounded-full border-2 border-line" aria-hidden="true" />
                    <span class="mr-auto">{{ step.label }}</span>
                    <ChevronRight class="size-5 shrink-0 text-muted" aria-hidden="true" />
                </button>
            </li>
        </ul>
        <p class="mt-2 text-sm text-muted">Telefon, Adresse und Bild sind freiwillig. Telefon und Adresse sehen die Mitglieder deiner Familien.</p>
    </section>
</template>
