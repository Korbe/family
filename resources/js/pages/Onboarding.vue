<script setup lang="ts">
import ColorPicker from '@/components/ColorPicker.vue';
import AddressFields from '@/components/AddressFields.vue';
import Field from '@/components/Field.vue';
import InstallHint from '@/components/InstallHint.vue';
import PushToggle from '@/components/PushToggle.vue';
import PlainLayout from '@/layouts/PlainLayout.vue';
import type { PaletteChoice, Presets } from '@/types';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';

defineOptions({ layout: PlainLayout });
const props = defineProps<{ step: number; presets: Presets }>();
const me = usePage().props.auth!;

const password = useForm({ password: '', password_confirmation: '' });
const profile = useForm({ birth_date: '', phone: '', street: '', house_number: '', postal_code: '', city: '' });
const color = useForm<{ choice: PaletteChoice }>({ choice: { source: 'preset', preset: Object.keys(props.presets)[0], color: null } });
const finish = useForm({});
</script>

<template>
    <Head title="Willkommen" />
    <p class="text-sm font-semibold text-muted">Schritt {{ step }} von 4</p>
    <div class="mt-2 mb-6 grid grid-cols-4 gap-1.5" aria-hidden="true">
        <span v-for="index in 4" :key="index" class="h-1.5 rounded-full" :class="index <= step ? 'bg-accent' : 'bg-line'" />
    </div>

    <form v-if="step === 1" class="space-y-5" @submit.prevent="password.post('/onboarding/passwort')">
        <h1 class="text-3xl font-bold">Hallo {{ me.first_name }}, wähle dein Passwort</h1>
        <Field v-model="password.password" label="Passwort" type="password" autocomplete="new-password" required autofocus hint="Mindestens 8 Zeichen" :error="password.errors.password" />
        <Field v-model="password.password_confirmation" label="Passwort wiederholen" type="password" autocomplete="new-password" required />
        <button type="submit" class="btn btn-primary w-full" :disabled="password.processing">Weiter</button>
    </form>

    <form v-else-if="step === 2" class="space-y-5" @submit.prevent="profile.post('/onboarding/profil')">
        <h1 class="text-3xl font-bold">Wann hast du Geburtstag?</h1>
        <Field v-model="profile.birth_date" label="Geburtsdatum" type="date" autocomplete="bday" required :error="profile.errors.birth_date" />
        <Field v-model="profile.phone" label="Telefon (freiwillig)" type="tel" autocomplete="tel" :error="profile.errors.phone" />
        <AddressFields :form="profile" />
        <p class="text-sm text-muted">Diese Angaben sehen nur Mitglieder deiner Familien. Du kannst sie später ändern.</p>
        <button type="submit" class="btn btn-primary w-full" :disabled="profile.processing">Weiter</button>
    </form>

    <div v-else-if="step === 3" class="space-y-5">
        <h1 class="text-3xl font-bold">Welche Farbe bist du?</h1>
        <p class="text-muted">Daran erkennt dich deine Familie in jedem Gespräch.</p>
        <ColorPicker v-model="color.choice" :presets="presets" />
        <button type="button" class="btn btn-primary w-full" :disabled="color.processing" @click="color.transform((data) => data.choice as never).post('/onboarding/farbe')">Diese Farbe nehmen</button>
    </div>

    <div v-else class="space-y-6">
        <h1 class="text-3xl font-bold">Hol dir die App aufs Gerät</h1>
        <div>
            <p class="mb-3 text-muted">Mit eigenem Symbol und ohne Browserleiste. Das ist freiwillig und geht auch später unter „Mein Konto“.</p>
            <InstallHint />
        </div>
        <div>
            <h2 class="mb-2 text-lg font-bold">Benachrichtigungen</h2>
            <PushToggle />
        </div>
        <button type="button" class="btn btn-quiet w-full" :disabled="finish.processing" @click="finish.post('/onboarding/abschluss')">Fertig, los geht’s</button>
    </div>

    <button type="button" class="mt-6 min-h-11 text-sm text-muted hover:underline" @click="router.post('/logout')">Abmelden</button>
</template>
