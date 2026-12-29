<script setup lang="ts">
import Field from '@/components/Field.vue';
import { dayKey, formatDate, formatTime, relativeDay } from '@/lib/dates';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { Copy } from '@lucide/vue';
import { computed, ref } from 'vue';

const props = defineProps<{
    preferences: { push_feed: boolean; push_private: boolean; push_reminders: boolean };
    invitations: { id: number; email: string | null; shared: boolean; expires_at: string }[];
}>();
const page = usePage();
const family = computed(() => page.props.family!);
const base = computed(() => `/familie/${family.value.id}`);
const link = computed(() => page.props.flash.invite_link);

const name = useForm({ name: family.value.name });
const invite = useForm({ email: '' });
const group = useForm({ shared: true });
const sharedLink = ref(false);
const preferences = useForm({ ...props.preferences });
const removal = useForm({ name: '' });
const leaving = ref(false);
const copied = ref(false);
const leaveError = computed(() => (page.props.errors as Record<string, string>).role);

const options = [
    { key: 'push_feed' as const, label: 'Neue Beiträge im Feed' },
    { key: 'push_private' as const, label: 'Private Nachrichten' },
    { key: 'push_reminders' as const, label: 'Meine persönlichen Erinnerungen, auch Wichteln' },
];

async function copy() {
    await navigator.clipboard?.writeText(link.value!);
    copied.value = true;
    setTimeout(() => (copied.value = false), 2000);
}
const sendInvite = () =>
    invite.post(`${base.value}/einladungen`, {
        preserveScroll: true,
        onSuccess: () => {
            sharedLink.value = false;
            invite.reset();
        },
    });
const createGroupLink = () => group.post(`${base.value}/einladungen`, { preserveScroll: true, onSuccess: () => (sharedLink.value = true) });
const openUntil = (entry: { shared: boolean; expires_at: string }) =>
    entry.shared ? `${relativeDay(dayKey(new Date(entry.expires_at)))}, ${formatTime(entry.expires_at)}` : formatDate(entry.expires_at.slice(0, 10));
</script>

<template>
    <Head title="Einstellungen" />
    <div class="mx-auto max-w-2xl space-y-4 p-3 sm:p-6">
        <h1 class="px-1 text-2xl font-bold sm:text-3xl">Einstellungen</h1>

        <section v-if="family.can_invite" class="card">
            <h2 class="text-lg font-bold">Jemanden einladen</h2>
            <p class="mt-1 text-muted">Der Link gilt 14 Tage und für genau eine Person. Schick ihn selbst weiter oder lass ihn per E-Mail zustellen.</p>
            <form class="mt-4 space-y-4" @submit.prevent="sendInvite">
                <Field v-model="invite.email" label="E-Mail-Adresse (freiwillig)" type="email" autocomplete="off" :error="invite.errors.email" />
                <button type="submit" class="btn btn-primary" :disabled="invite.processing">{{ invite.email ? 'Einladung senden' : 'Einladungslink erstellen' }}</button>
            </form>
            <div class="mt-5 border-t border-line pt-4">
                <h3 class="font-bold">Mehrere auf einmal einladen</h3>
                <p class="mt-1 text-muted">Ein Gruppenlink gilt 24 Stunden für beliebig viele Personen. Wer ihn bekommt, kann beitreten und den ganzen Feed sehen.</p>
                <button type="button" class="btn btn-quiet mt-3" :disabled="group.processing" @click="createGroupLink">Gruppenlink erstellen</button>
            </div>
            <div v-if="link" class="mt-4 rounded-2xl bg-canvas p-4">
                <label for="invite-link" class="text-sm font-semibold">{{ sharedLink ? 'Gruppenlink für 24 Stunden' : 'Einladungslink für eine Person' }}, nur jetzt sichtbar</label>
                <div class="mt-2 flex gap-2">
                    <input id="invite-link" :value="link" readonly class="field min-w-0 flex-1" @focus="($event.target as HTMLInputElement).select()" />
                    <button type="button" class="btn btn-quiet shrink-0" @click="copy"><Copy class="size-5" aria-hidden="true" /> {{ copied ? 'Kopiert' : 'Kopieren' }}</button>
                </div>
            </div>
            <ul v-if="invitations.length" class="mt-4 divide-y divide-line border-t border-line">
                <li v-for="entry in invitations" :key="entry.id" class="flex items-center justify-between gap-3 py-2">
                    <div class="min-w-0"><p class="truncate font-medium">{{ entry.shared ? 'Gruppenlink' : (entry.email ?? 'Link ohne E-Mail') }}</p><p class="text-sm text-muted">Offen bis {{ openUntil(entry) }}</p></div>
                    <button type="button" class="min-h-11 px-2 font-semibold text-danger hover:underline" @click="router.delete(`${base}/einladungen/${entry.id}`, { preserveScroll: true })">Zurückziehen</button>
                </li>
            </ul>
        </section>

        <section class="card">
            <h2 class="text-lg font-bold">Benachrichtigungen</h2>
            <p class="mt-1 text-muted">Gilt nur für {{ family.name }}. Pro Gerät schaltest du sie unter „Mein Konto“ ein.</p>
            <div class="mt-3">
                <label v-for="option in options" :key="option.key" class="flex min-h-11 items-center gap-3">
                    <input v-model="preferences[option.key]" type="checkbox" class="size-5 accent-accent" @change="preferences.put(`${base}/benachrichtigungen`, { preserveScroll: true })" />
                    {{ option.label }}
                </label>
            </div>
        </section>

        <section v-if="family.is_admin" class="card">
            <h2 class="text-lg font-bold">Name der Familie</h2>
            <form class="mt-4 space-y-4" @submit.prevent="name.put(`${base}/einstellungen`, { preserveScroll: true })">
                <Field v-model="name.name" label="Name" maxlength="80" required :error="name.errors.name" />
                <button type="submit" class="btn btn-quiet" :disabled="name.processing">Namen speichern</button>
            </form>
        </section>

        <section class="card">
            <h2 class="text-lg font-bold">Familie verlassen</h2>
            <p class="mt-1 text-muted">Du siehst danach nichts mehr aus {{ family.name }}. Deine bisherigen Beiträge bleiben für die anderen erhalten.</p>
            <p v-if="leaveError" class="mt-2 text-sm text-danger" role="alert">{{ leaveError }}</p>
            <button type="button" class="btn btn-danger mt-4" @click="leaving ? router.delete(`${base}/mitgliedschaft`, { preserveScroll: true }) : (leaving = true)">{{ leaving ? 'Wirklich verlassen' : 'Familie verlassen' }}</button>
        </section>

        <section v-if="family.is_admin" class="card">
            <h2 class="text-lg font-bold">Familie löschen</h2>
            <p class="mt-1 text-muted">Löscht Feed, Chats, Termine und Fotos für alle Mitglieder. Das lässt sich nicht rückgängig machen.</p>
            <form class="mt-4 space-y-4" @submit.prevent="removal.delete(base, { preserveScroll: true })">
                <Field v-model="removal.name" :label="`Zur Bestätigung „${family.name}“ eintippen`" autocomplete="off" :error="removal.errors.name" />
                <button type="submit" class="btn btn-danger" :disabled="removal.processing || removal.name !== family.name">Endgültig löschen</button>
            </form>
        </section>
    </div>
</template>
