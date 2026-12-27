<script setup lang="ts">
import Avatar from '@/components/Avatar.vue';
import FamilySwitcher from '@/components/FamilySwitcher.vue';
import { unread } from '@/lib/unread';
import { Link, router, usePage } from '@inertiajs/vue3';
import { CalendarDays, Gift, House, Images, Lightbulb, MessageCircle, Settings, Users } from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

const page = usePage();
const family = computed(() => page.props.family);
const me = computed(() => page.props.auth!);
const base = computed(() => (family.value ? `/familie/${family.value.id}` : null));

watch(family, (value) => Object.assign(unread, value?.unread ?? { feed: 0, chats: 0 }), { immediate: true });

// Merkt sich, wo jemand war, falls dort etwas nicht funktioniert hat.
const reportUrl = computed(() => (page.url.startsWith('/meldungen') ? '/meldungen' : `/meldungen?seite=${encodeURIComponent(page.url.split('?')[0])}`));

const nav = computed(() => {
    if (!base.value) return [];
    return [
        { label: 'Feed', href: `${base.value}/feed`, icon: House, count: unread.feed, mobile: true },
        { label: 'Chats', href: `${base.value}/chats`, icon: MessageCircle, count: unread.chats, mobile: true },
        { label: 'Kalender', href: `${base.value}/kalender`, icon: CalendarDays, count: 0, mobile: true },
        { label: 'Galerie', href: `${base.value}/galerie`, icon: Images, count: 0, mobile: true },
        { label: 'Mitglieder', href: `${base.value}/mitglieder`, icon: Users, count: 0, mobile: true },
        { label: 'Wichteln', href: `${base.value}/wichteln`, icon: Gift, count: 0, mobile: false },
        { label: 'Einstellungen', href: `${base.value}/einstellungen`, icon: Settings, count: 0, mobile: false },
        me.value.new_reports === null
            ? { label: 'Wünsche & Fehler', href: reportUrl.value, icon: Lightbulb, count: 0, mobile: false }
            : { label: 'Meldungen', href: '/meldungen/eingang', icon: Lightbulb, count: me.value.new_reports, mobile: false },
    ];
});
const isActive = (href: string) => page.url.split('?')[0].startsWith(href.split('?')[0]);

const status = ref<string | null>(null);
let statusTimer: ReturnType<typeof setTimeout>;
watch(
    () => page.props.flash,
    (flash) => {
        if (!flash.status) return;
        status.value = flash.status;
        clearTimeout(statusTimer);
        statusTimer = setTimeout(() => (status.value = null), 4000);
    },
    { immediate: true },
);

// Feed und offene Chats fragen selbst nach, die übrigen Seiten nur die Zähler.
function refreshCounters() {
    if (!document.hidden && family.value && !/\/(feed|chats\/\d+)$/.test(page.url.split('?')[0])) {
        router.reload({ only: ['family', 'auth'] });
    }
}
let counterTimer: ReturnType<typeof setInterval>;
onMounted(() => {
    counterTimer = setInterval(refreshCounters, 30000);
    navigator.serviceWorker?.addEventListener('message', refreshCounters);
});
onBeforeUnmount(() => {
    clearInterval(counterTimer);
    clearTimeout(statusTimer);
    navigator.serviceWorker?.removeEventListener('message', refreshCounters);
});
</script>

<template>
    <div
        class="flex h-dvh flex-col md:grid md:grid-cols-[16rem_1fr] md:grid-rows-[auto_1fr]"
        :style="{ '--color-accent': me.palette.accent }"
    >
        <a href="#inhalt" class="btn btn-primary sr-only z-50 focus:not-sr-only focus:absolute focus:top-2 focus:left-2">Zum Inhalt</a>

        <header
            class="relative z-20 flex items-center justify-between gap-3 bg-surface pt-[env(safe-area-inset-top)] pr-3 pl-1 md:col-span-2 md:pr-5 md:pl-4"
        >
            <div class="flex min-w-0 items-center">
                <Link :href="base ? `${base}/feed` : '/'" class="flex size-11 shrink-0 items-center justify-center rounded-xl hover:bg-canvas" aria-label="Zum Feed">
                    <img src="/icons/logo.svg" alt="" width="28" height="28" />
                </Link>
                <FamilySwitcher class="min-w-0" />
            </div>
            <Link href="/konto" class="my-2 flex min-h-11 shrink-0 items-center gap-2.5 rounded-full pl-1 md:pl-3" aria-label="Mein Konto">
                <span class="hidden text-sm font-semibold md:inline">{{ me.first_name }}</span>
                <Avatar :person="me" :size="36" />
            </Link>
            <!-- Farbband der Familie: ein Abschnitt je Mitglied, wechselt mit der Familie -->
            <div class="absolute inset-x-0 bottom-0 flex h-1 translate-y-full" aria-hidden="true">
                <span v-for="(color, index) in family?.colors ?? []" :key="index" class="flex-1" :style="{ background: color }" />
            </div>
        </header>

        <nav v-if="nav.length" class="mt-1 hidden flex-col gap-1 overflow-y-auto bg-surface p-3 md:flex" aria-label="Hauptnavigation">
            <Link
                v-for="entry in nav"
                :key="entry.href"
                :href="entry.href"
                :aria-current="isActive(entry.href) ? 'page' : undefined"
                class="flex min-h-11 items-center gap-3 rounded-xl px-3 font-medium text-muted hover:bg-canvas aria-[current]:bg-canvas aria-[current]:font-semibold aria-[current]:text-accent"
            >
                <component :is="entry.icon" class="size-5" aria-hidden="true" />
                {{ entry.label }}
                <span v-if="entry.count" class="ml-auto min-w-6 rounded-full bg-accent px-1.5 text-center text-xs leading-6 font-semibold text-white">
                    {{ entry.count > 99 ? '99+' : entry.count }}<span class="sr-only"> neu</span>
                </span>
            </Link>
        </nav>

        <main id="inhalt" tabindex="-1" class="mt-1 min-h-0 flex-1 overflow-y-auto outline-none" :class="{ 'md:col-span-2': !nav.length }">
            <slot />
        </main>

        <nav
            v-if="nav.length"
            class="grid grid-cols-5 border-t border-line bg-surface pb-[env(safe-area-inset-bottom)] md:hidden"
            aria-label="Hauptnavigation"
        >
            <Link
                v-for="entry in nav.filter((item) => item.mobile)"
                :key="entry.href"
                :href="entry.href"
                :aria-current="isActive(entry.href) ? 'page' : undefined"
                class="relative flex min-h-14 flex-col items-center justify-center gap-0.5 text-xs text-muted aria-[current]:font-semibold aria-[current]:text-accent"
            >
                <component :is="entry.icon" class="size-6" aria-hidden="true" />
                {{ entry.label }}
                <span
                    v-if="entry.count"
                    class="absolute top-1 left-1/2 ml-1.5 min-w-5 rounded-full bg-accent px-1 text-center text-[0.6875rem] leading-5 font-semibold text-white"
                >
                    {{ entry.count > 99 ? '99+' : entry.count }}<span class="sr-only"> ungelesen</span>
                </span>
            </Link>
        </nav>

        <div class="pointer-events-none fixed inset-x-0 top-20 z-40 flex justify-center px-4" role="status">
            <p v-if="status" class="rounded-full bg-ink px-4 py-2 text-sm font-medium text-white shadow-lg">{{ status }}</p>
        </div>
    </div>
</template>
