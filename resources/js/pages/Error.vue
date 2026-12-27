<script setup lang="ts">
import PlainLayout from '@/layouts/PlainLayout.vue';
import { Head, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

defineOptions({ layout: PlainLayout });
const props = defineProps<{ status: number }>();
const text = computed(
    () =>
        ({
            403: ['Das darfst du hier nicht', 'Dafür braucht es Verwaltungsrechte in dieser Familie.'],
            404: ['Hier ist nichts', 'Die Seite gibt es nicht, oder du hast keinen Zugriff darauf.'],
            419: ['Die Seite war zu lange offen', 'Bitte lade sie neu und versuche es noch einmal.'],
            429: ['Kurz durchatmen', 'Das waren sehr viele Anfragen. Versuche es in einer Minute noch einmal.'],
            503: ['Gleich wieder da', 'Die App wird gerade aktualisiert.'],
        })[props.status] ?? ['Da ist etwas schiefgegangen', 'Der Fehler wurde festgehalten. Bitte versuche es später noch einmal.'],
);
// Bei unbekannten Adressen fehlt die Angabe, wer angemeldet ist (undefined). Nur null heißt sicher: niemand.
const page = usePage();
const reportUrl = computed(() =>
    page.props.auth !== null && [404, 500].includes(props.status) ? `/meldungen?art=bug&seite=${encodeURIComponent(page.url.split('?')[0])}` : null,
);
</script>

<template>
    <Head :title="text[0]" />
    <h1 class="text-3xl font-bold">{{ text[0] }}</h1>
    <p class="mt-3 text-muted">{{ text[1] }}</p>
    <div class="mt-6 flex flex-wrap gap-3">
        <a href="/" class="btn btn-primary">Zur App</a>
        <a v-if="reportUrl" :href="reportUrl" class="btn btn-quiet">Fehler melden</a>
    </div>
</template>
