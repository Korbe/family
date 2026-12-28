<script setup lang="ts">
import Avatar from '@/components/Avatar.vue';
import AvatarCropper from '@/components/AvatarCropper.vue';
import ColorPicker from '@/components/ColorPicker.vue';
import AddressFields from '@/components/AddressFields.vue';
import Field from '@/components/Field.vue';
import InstallHint from '@/components/InstallHint.vue';
import ProfileProgress from '@/components/ProfileProgress.vue';
import PushToggle from '@/components/PushToggle.vue';
import { disablePush } from '@/lib/push';
import type { Completion, PaletteChoice, Presets } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps<{
    profile: { first_name: string; last_name: string; email: string; birth_date: string; phone: string | null; street: string | null; house_number: string | null; postal_code: string | null; city: string | null };
    palette: { source: PaletteChoice['source']; preset: string | null; bubble_color: string } | null;
    presets: Presets;
    completion: Completion;
}>();
const me = computed(() => usePage().props.auth!);

const profile = useForm({ ...props.profile, current_password: '' });
const color = useForm<{ choice: PaletteChoice }>({
    choice: props.palette
        ? { source: props.palette.source, preset: props.palette.preset, color: props.palette.source === 'preset' ? null : props.palette.bubble_color }
        : { source: 'preset', preset: 'see', color: null },
});
const password = useForm({ current_password: '', password: '', password_confirmation: '' });
const removal = useForm({ password: '' });
const avatar = useForm<{ photo: File | null }>({ photo: null });
const input = ref<HTMLInputElement>();
const picked = ref<File | null>(null);
const saved = ref(false);
const loggingOut = ref(false);

const keep = { preserveScroll: true };
const saveProfile = () => profile.put('/user/profile-information', { ...keep, onSuccess: () => profile.reset('current_password') });
const savePassword = () =>
    password.put('/user/password', {
        ...keep,
        onSuccess: () => {
            password.reset();
            saved.value = true;
        },
    });
function pickAvatar(event: Event) {
    const target = event.target as HTMLInputElement;
    const file = target.files?.[0];
    target.value = '';
    if (!file) return;
    avatar.clearErrors();
    picked.value = file;
}
function saveAvatar(photo: File) {
    avatar.photo = photo;
    avatar.post('/konto/profilbild', { ...keep, onSuccess: () => (picked.value = null) });
}
function goTo(step: string) {
    if (step === 'avatar') {
        input.value?.click();
        return;
    }
    const target = document.getElementById(`schritt-${step}`);
    target?.scrollIntoView({ block: 'center' });
    target?.querySelector<HTMLElement>('input, button')?.focus({ preventScroll: true });
}
async function logout() {
    loggingOut.value = true;
    await disablePush().catch(() => undefined);
    router.post('/logout');
}
</script>

<template>
    <Head title="Mein Konto" />
    <div class="mx-auto max-w-2xl space-y-4 p-3 sm:p-6">
        <div class="flex items-center justify-between gap-3 px-1">
            <h1 class="text-2xl font-bold sm:text-3xl">Mein Konto</h1>
            <button type="button" class="btn btn-quiet" :disabled="loggingOut" @click="logout">Abmelden</button>
        </div>

        <ProfileProgress v-if="completion.percent < 100" :completion="completion" @go="goTo" />

        <section class="card">
            <h2 class="text-lg font-bold">Profil</h2>
            <div class="mt-4 flex flex-wrap items-center gap-4">
                <Avatar :person="me" :size="72" />
                <input ref="input" type="file" accept="image/jpeg,image/png,image/webp" class="hidden" @change="pickAvatar" />
                <button type="button" class="btn btn-quiet" :disabled="avatar.processing" @click="input?.click()">Profilbild wählen</button>
                <button v-if="me.avatar" type="button" class="min-h-11 px-2 font-semibold text-danger hover:underline" @click="router.delete('/konto/profilbild', keep)">Entfernen</button>
                <AvatarCropper v-if="picked" :file="picked" :busy="avatar.processing" :error="Object.values(avatar.errors)[0]" @close="picked = null" @crop="saveAvatar" />
            </div>
            <form class="mt-5 grid gap-4 sm:grid-cols-2" @submit.prevent="saveProfile">
                <Field v-model="profile.first_name" label="Vorname" autocomplete="given-name" required :error="profile.errors.first_name" />
                <Field v-model="profile.last_name" label="Nachname" autocomplete="family-name" required :error="profile.errors.last_name" />
                <Field v-model="profile.email" class="sm:col-span-2" label="E-Mail" type="email" autocomplete="email" required :error="profile.errors.email" />
                <p v-if="!me.email_confirmed && profile.email.toLowerCase() === props.profile.email" class="-mt-2 text-sm sm:col-span-2">
                    Noch nicht bestätigt.
                    <button type="button" class="min-h-11 font-semibold text-accent hover:underline" @click="router.post('/konto/email-bestaetigen', {}, keep)">Link senden</button>
                </p>
                <Field v-if="profile.email.toLowerCase() !== props.profile.email" v-model="profile.current_password" label="Aktuelles Passwort" type="password" autocomplete="current-password" hint="Zur Sicherheit beim Ändern der E-Mail" :error="profile.errors.current_password" />
                <Field v-model="profile.birth_date" label="Geburtsdatum" type="date" autocomplete="bday" required :error="profile.errors.birth_date" />
                <div id="schritt-phone"><Field v-model="profile.phone" label="Telefon (freiwillig)" type="tel" autocomplete="tel" :error="profile.errors.phone" /></div>
                <AddressFields id="schritt-address" :form="profile" class="sm:col-span-2" />
                <p class="text-sm text-muted sm:col-span-2">Diese Angaben sehen die Mitglieder aller Familien, in denen du bist.</p>
                <div class="flex items-center gap-3 sm:col-span-2">
                    <button type="submit" class="btn btn-primary" :disabled="profile.processing">Profil speichern</button>
                    <span v-if="profile.recentlySuccessful" class="text-sm text-muted" role="status">Gespeichert</span>
                </div>
            </form>
        </section>

        <section class="card">
            <h2 class="mb-4 text-lg font-bold">Meine Farbe</h2>
            <ColorPicker v-model="color.choice" :presets="presets" />
            <button type="button" class="btn btn-primary mt-5" :disabled="color.processing" @click="color.transform((data) => data.choice as never).put('/konto/farbe', keep)">Farbe speichern</button>
        </section>

        <section class="card">
            <h2 class="mb-2 text-lg font-bold">Benachrichtigungen</h2>
            <PushToggle />
        </section>

        <section class="card">
            <h2 class="mb-2 text-lg font-bold">App installieren</h2>
            <InstallHint />
        </section>

        <section class="card">
            <h2 class="text-lg font-bold">Passwort ändern</h2>
            <form class="mt-4 space-y-4" @submit.prevent="savePassword">
                <input type="text" :value="props.profile.email" autocomplete="username" class="hidden" readonly />
                <Field v-model="password.current_password" label="Aktuelles Passwort" type="password" autocomplete="current-password" required :error="password.errors.current_password" />
                <Field v-model="password.password" label="Neues Passwort" type="password" autocomplete="new-password" required hint="Mindestens 8 Zeichen" :error="password.errors.password" />
                <Field v-model="password.password_confirmation" label="Neues Passwort wiederholen" type="password" autocomplete="new-password" required />
                <div class="flex items-center gap-3">
                    <button type="submit" class="btn btn-quiet" :disabled="password.processing">Passwort ändern</button>
                    <span v-if="saved" class="text-sm text-muted" role="status">Geändert</span>
                </div>
            </form>
        </section>

        <section class="card">
            <h2 class="text-lg font-bold">Wünsche & Fehler</h2>
            <p class="mt-1 text-muted">Fehlt dir etwas in der App, oder geht etwas nicht?</p>
            <div class="mt-4 flex flex-wrap gap-3">
                <Link v-if="me.new_reports !== null" href="/meldungen/eingang" class="btn btn-primary">Eingang ({{ me.new_reports }} neu)</Link>
                <Link href="/meldungen" class="btn btn-quiet">Etwas melden</Link>
            </div>
        </section>

        <section class="card">
            <h2 class="text-lg font-bold">Meine Daten</h2>
            <p class="mt-1 text-muted">Lade alles herunter, was du in der App eingegeben hast.</p>
            <a href="/konto/daten" class="btn btn-quiet mt-4" download>Daten herunterladen</a>
        </section>

        <section class="card">
            <h2 class="text-lg font-bold">Konto löschen</h2>
            <p class="mt-1 text-muted">Löscht dein Profil, deine Nachrichten und deine Fotos in allen Familien. Das lässt sich nicht rückgängig machen.</p>
            <form class="mt-4 space-y-4" @submit.prevent="removal.delete('/konto', keep)">
                <Field v-model="removal.password" label="Passwort zur Bestätigung" type="password" autocomplete="current-password" required :error="removal.errors.password" />
                <button type="submit" class="btn btn-danger" :disabled="removal.processing">Konto endgültig löschen</button>
            </form>
        </section>
    </div>
</template>
