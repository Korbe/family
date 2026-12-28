<script setup lang="ts">
import ChatThread from '@/components/ChatThread.vue';
import InstallBanner from '@/components/InstallBanner.vue';
import { eventStart, eventTime, relativeDay } from '@/lib/dates';
import { useInstall } from '@/lib/install';
import { usePush } from '@/lib/push';
import type { CalendarEvent, Completion, Timeline } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { Bell, CalendarDays, Mail, UserRound, X } from '@lucide/vue';
import { computed, ref } from 'vue';

const props = defineProps<{ timeline: Timeline; upcoming: CalendarEvent[]; completion: Completion }>();

const page = usePage();
const base = computed(() => `/familie/${page.props.family!.id}`);

// Nach dem Schließen kommen diese Hinweise erst nach einer Woche wieder.
const WEEK = 7 * 24 * 60 * 60 * 1000;
const EMAIL_DISMISSED = `email-hinweis-geschlossen-am-${page.props.auth!.id}`;
const emailDismissed = ref(Date.now() - Number(localStorage.getItem(EMAIL_DISMISSED)) < WEEK);
function dismissEmail() {
    emailDismissed.value = true;
    localStorage.setItem(EMAIL_DISMISSED, String(Date.now()));
}

const INSTALL_DISMISSED = 'installieren-geschlossen-am';
const { canInstall } = useInstall();
const installDismissed = ref(Date.now() - Number(localStorage.getItem(INSTALL_DISMISSED)) < WEEK);
function dismissInstall() {
    installDismissed.value = true;
    localStorage.setItem(INSTALL_DISMISSED, String(Date.now()));
}

const DISMISSED = 'push-hinweis-geschlossen';
const { state, enable } = usePush();
const dismissed = ref(localStorage.getItem(DISMISSED) === '1');
function dismiss() {
    dismissed.value = true;
    localStorage.setItem(DISMISSED, '1');
}

const PROFILE_DISMISSED = `profil-hinweis-geschlossen-${page.props.auth!.id}`;
const profileDismissed = ref(localStorage.getItem(PROFILE_DISMISSED) === '1');
const nextStep = computed(() => props.completion.steps.find((step) => !step.done));
function dismissProfile() {
    profileDismissed.value = true;
    localStorage.setItem(PROFILE_DISMISSED, '1');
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
            <!-- Immer nur ein Hinweis auf einmal -->
            <div v-if="!page.props.auth!.email_confirmed && !emailDismissed" class="flex items-center gap-3 border-b border-line bg-surface py-1.5 pr-1 pl-4 text-sm">
                <Mail class="size-5 shrink-0 text-accent" aria-hidden="true" />
                <Link href="/konto" class="mr-auto flex min-h-11 min-w-0 flex-col justify-center hover:underline">
                    <span class="font-semibold">E-Mail bestätigen</span>
                    <span class="truncate text-muted">{{ page.props.auth!.email }}</span>
                </Link>
                <button type="button" class="min-h-11 shrink-0 px-2 font-semibold text-accent hover:underline" @click="router.post('/konto/email-bestaetigen', {}, { preserveScroll: true, preserveState: true })">Link senden</button>
                <button type="button" class="flex size-11 shrink-0 items-center justify-center rounded-full hover:bg-canvas" aria-label="Hinweis schließen" @click="dismissEmail"><X class="size-4" aria-hidden="true" /></button>
            </div>
            <InstallBanner v-else-if="canInstall && !installDismissed" @close="dismissInstall" />
            <div v-else-if="state === 'off' && !dismissed" class="flex items-center gap-3 border-b border-line bg-surface py-1.5 pr-1 pl-4 text-sm">
                <Bell class="size-5 shrink-0 text-accent" aria-hidden="true" />
                <p class="mr-auto">Sofort erfahren, wenn jemand schreibt?</p>
                <button type="button" class="min-h-11 px-2 font-semibold text-accent hover:underline" @click="enable().catch(() => undefined)">Einschalten</button>
                <button type="button" class="flex size-11 items-center justify-center rounded-full hover:bg-canvas" aria-label="Hinweis schließen" @click="dismiss"><X class="size-4" aria-hidden="true" /></button>
            </div>
            <div v-else-if="state !== 'loading' && nextStep && !profileDismissed" class="flex items-center gap-3 border-b border-line bg-surface py-1.5 pr-1 pl-4 text-sm">
                <UserRound class="size-5 shrink-0 text-accent" aria-hidden="true" />
                <Link href="/konto" class="mr-auto flex min-h-11 min-w-0 flex-col justify-center hover:underline">
                    <span class="font-semibold">Dein Profil ist zu {{ completion.percent }} % vollständig</span>
                    <span class="text-muted">Nächster Schritt: {{ nextStep.label }}</span>
                </Link>
                <button type="button" class="flex size-11 shrink-0 items-center justify-center rounded-full hover:bg-canvas" aria-label="Hinweis schließen" @click="dismissProfile"><X class="size-4" aria-hidden="true" /></button>
            </div>
        </template>
        <template #empty>
            <div class="my-auto px-4 py-10 text-center">
                <p class="font-display text-2xl font-bold">Hier beginnt euer Gespräch</p>
                <p class="mt-2 text-muted">Schreib die erste Nachricht oder teile ein Foto.</p>
                <Link v-if="page.props.family!.can_invite" :href="`${base}/einstellungen`" class="btn btn-quiet mt-5">Familie einladen</Link>
            </div>
        </template>
    </ChatThread>
</template>
