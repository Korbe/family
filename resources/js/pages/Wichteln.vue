<script setup lang="ts">
import Avatar from '@/components/Avatar.vue';
import Field from '@/components/Field.vue';
import WichtelExclusions from '@/components/WichtelExclusions.vue';
import WichtelMembers from '@/components/WichtelMembers.vue';
import type { Person } from '@/types';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { Gift } from '@lucide/vue';
import { computed, ref } from 'vue';

const props = defineProps<{
    round: {
        name: string;
        drawn: boolean;
        excluded: boolean;
        my_wish: string | null;
        recipient: { person: Person; wish: string } | null;
        participants: Person[];
        missing: string[];
    } | null;
    min_participants: number;
    members: Person[];
    excluded: number[];
}>();
const page = usePage();
const isAdmin = computed(() => page.props.family!.is_admin);
const base = computed(() => `/familie/${page.props.family!.id}/wichteln`);
const errors = computed(() => page.props.errors as Record<string, string>);

const start = useForm({ name: `Wichteln ${new Date().getFullYear()}`, excluded: [] as number[] });
const wish = useForm({ wish: props.round?.my_wish ?? '' });
const confirming = ref<'draw' | 'end' | null>(null);
const busy = ref(false);
const options = {
    preserveScroll: true,
    onStart: () => (busy.value = true),
    onFinish: () => {
        busy.value = false;
        confirming.value = null;
    },
};
</script>

<template>
    <Head title="Wichteln" />
    <div class="mx-auto max-w-2xl space-y-4 p-3 sm:p-6">
        <h1 class="px-1 text-2xl font-bold break-words sm:text-3xl">{{ round?.name ?? 'Wichteln' }}</h1>

        <section v-if="!round" class="card">
            <template v-if="isAdmin">
                <h2 class="text-lg font-bold">Neue Runde starten</h2>
                <p class="mt-1 text-muted">Danach trägt jede Person einen Wunsch ein, und du losest aus.</p>
                <form class="mt-4 space-y-4" @submit.prevent="start.post(base, { preserveScroll: true })">
                    <Field v-model="start.name" label="Name der Runde" maxlength="120" required :error="start.errors.name" />
                    <WichtelMembers v-model="start.excluded" :members="members" :error="start.errors.excluded" />
                    <button type="submit" class="btn btn-primary" :disabled="start.processing"><Gift class="size-5" aria-hidden="true" /> Runde starten</button>
                </form>
            </template>
            <p v-else class="text-muted">Gerade läuft keine Runde. Starten kann sie, wer eure Familie verwaltet.</p>
        </section>

        <template v-else>
            <section v-if="round.recipient" class="rounded-[1.25rem] p-6" :style="{ background: round.recipient.person.palette.bubble, color: round.recipient.person.palette.text }">
                <p class="font-semibold">Du beschenkst</p>
                <div class="mt-3 flex items-center gap-4">
                    <span class="rounded-full border-2 border-current"><Avatar :person="round.recipient.person" :size="72" /></span>
                    <p class="min-w-0 font-display text-3xl font-bold break-words">{{ round.recipient.person.name }}</p>
                </div>
                <p class="mt-5 text-sm font-semibold">Wunsch</p>
                <p class="text-lg break-words whitespace-pre-wrap">{{ round.recipient.wish }}</p>
                <p class="mt-5 text-sm">Nur du siehst das. Nicht verraten!</p>
            </section>
            <section v-else-if="round.drawn" class="card">
                <p class="text-muted">{{ round.my_wish ? 'Die Person, die du gezogen hast, hat ihr Konto gelöscht. Bitte lasst neu auslosen.' : 'Diese Runde ist schon ausgelost, du bist nicht dabei.' }}</p>
            </section>

            <section v-if="!round.drawn && round.excluded" class="card">
                <p class="text-muted">In dieser Runde machst du nicht mit.</p>
            </section>
            <section v-else-if="!round.drawn" class="card">
                <h2 class="text-lg font-bold">Dein Wunsch</h2>
                <p class="mt-1 text-muted">Mit einem Wunsch bist du dabei. Lesen kann ihn nur, wer dich zieht.</p>
                <form class="mt-4 space-y-4" @submit.prevent="wish.put(`${base}/wunsch`, { preserveScroll: true, preserveState: true })">
                    <Field v-model="wish.wish" label="Ich wünsche mir" multiline maxlength="500" required :error="wish.errors.wish" />
                    <div class="flex flex-wrap items-center gap-3">
                        <button type="submit" class="btn btn-primary" :disabled="wish.processing">{{ round.my_wish ? 'Wunsch ändern' : 'Mitmachen' }}</button>
                        <button v-if="round.my_wish" type="button" class="min-h-11 px-2 font-semibold text-danger hover:underline" :disabled="busy" @click="router.delete(`${base}/wunsch`, options)">Nicht mehr mitmachen</button>
                    </div>
                </form>
            </section>
            <section v-else-if="round.my_wish" class="card">
                <h2 class="text-lg font-bold">Dein Wunsch</h2>
                <p class="mt-1 break-words whitespace-pre-wrap">{{ round.my_wish }}</p>
            </section>

            <section class="card">
                <h2 class="text-lg font-bold">Dabei ({{ round.participants.length }})</h2>
                <ul v-if="round.participants.length" class="mt-3 flex flex-wrap gap-x-5 gap-y-3">
                    <li v-for="person in round.participants" :key="person.id" class="flex items-center gap-2 font-medium"><Avatar :person="person" :size="32" /> {{ person.first_name }}</li>
                </ul>
                <p v-else class="mt-1 text-muted">Noch niemand.</p>
                <p v-if="!round.drawn && round.missing.length" class="mt-4 text-sm text-muted">Noch ohne Wunsch: {{ round.missing.join(', ') }}</p>
            </section>

            <WichtelExclusions v-if="isAdmin && !round.drawn" :url="`${base}/auswahl`" :members="members" :excluded="excluded" />

            <section v-if="isAdmin" class="card">
                <h2 class="text-lg font-bold">Verwaltung</h2>
                <p class="mt-1 text-muted">
                    <template v-if="round.drawn">Beende die Runde nach dem Fest. Danach sind Wünsche und Lose gelöscht, und du kannst eine neue starten.</template>
                    <template v-else-if="round.participants.length < min_participants">Zum Auslosen braucht es mindestens {{ min_participants }} Wünsche.</template>
                    <template v-else>Wer beim Auslosen keinen Wunsch eingetragen hat, ist nicht dabei. Danach lässt sich nichts mehr ändern.</template>
                </p>
                <p v-if="errors.draw" class="mt-2 text-sm text-danger" role="alert">{{ errors.draw }}</p>
                <div class="mt-4 flex flex-wrap gap-3">
                    <button v-if="!round.drawn" type="button" class="btn btn-primary" :disabled="busy || round.participants.length < min_participants" @click="confirming === 'draw' ? router.post(`${base}/auslosung`, {}, options) : (confirming = 'draw')">
                        <Gift class="size-5" aria-hidden="true" /> {{ confirming === 'draw' ? `Jetzt mit ${round.participants.length} Personen auslosen` : 'Auslosen' }}
                    </button>
                    <button type="button" class="btn btn-danger" :disabled="busy" @click="confirming === 'end' ? router.delete(base, options) : (confirming = 'end')">{{ confirming === 'end' ? 'Wirklich beenden und löschen' : 'Runde beenden' }}</button>
                </div>
            </section>
        </template>
    </div>
</template>
