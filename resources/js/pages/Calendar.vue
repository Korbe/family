<script setup lang="ts">
import EventDialog from '@/components/EventDialog.vue';
import { addDays, dayKey, eventEnd, eventStart, eventTime, formatMonth, fromDayKey, relativeDay } from '@/lib/dates';
import type { BirthdayEntry, CalendarEvent } from '@/types';
import { Head, router, usePage } from '@inertiajs/vue3';
import { Cake, ChevronLeft, ChevronRight, MapPin, Pencil, Plus } from '@lucide/vue';
import { computed, ref } from 'vue';

const props = defineProps<{
    month: string;
    events: CalendarEvent[];
    birthdays: BirthdayEntry[];
    upcoming: CalendarEvent[];
    upcoming_birthdays: BirthdayEntry[];
}>();
const page = usePage();
const base = computed(() => `/familie/${page.props.family!.id}/kalender`);

const today = dayKey(new Date());
const selected = ref(today.startsWith(props.month) ? today : `${props.month}-01`);
const dialog = ref<{ event: CalendarEvent | null } | null>(null);

const days = computed(() => {
    const first = fromDayKey(`${props.month}-01`);
    const offset = (first.getDay() + 6) % 7;
    const length = new Date(first.getFullYear(), first.getMonth() + 1, 0).getDate();
    const cells = Math.ceil((offset + length) / 7) * 7;
    return Array.from({ length: cells }, (_, index) => {
        const key = dayKey(addDays(first, index - offset));
        return { key, number: Number(key.slice(8)), inMonth: key.startsWith(props.month), events: eventsOn(key), birthdays: birthdaysOn(key) };
    });
});

function eventsOn(key: string) {
    return props.events.filter((event) => eventStart(event) <= key && eventEnd(event) >= key);
}
function birthdaysOn(key: string) {
    return props.birthdays.filter((entry) => entry.date === key);
}
const dayEvents = computed(() => eventsOn(selected.value));
const dayBirthdays = computed(() => birthdaysOn(selected.value));

const agenda = computed(() =>
    [
        ...props.upcoming.map((event) => ({ key: `e${event.id}`, date: eventStart(event) < today ? today : eventStart(event), title: event.title, detail: eventTime(event), cake: false })),
        ...props.upcoming_birthdays.map((entry) => ({ key: `b${entry.member_id}${entry.date}`, date: entry.date, title: `${entry.name} wird ${entry.age}`, detail: 'Geburtstag', cake: true })),
    ]
        .sort((a, b) => a.date.localeCompare(b.date))
        .slice(0, 8),
);

function go(by: number) {
    const date = fromDayKey(`${props.month}-01`);
    router.get(base.value, { monat: dayKey(new Date(date.getFullYear(), date.getMonth() + by, 1)).slice(0, 7) });
}
const label = (day: (typeof days.value)[number]) => {
    const count = day.events.length + day.birthdays.length;
    return `${relativeDay(day.key)}${count ? `, ${count} ${count === 1 ? 'Eintrag' : 'Einträge'}` : ''}`;
};
</script>

<template>
    <Head title="Kalender" />
    <div class="mx-auto max-w-6xl p-3 sm:p-6">
        <div class="mb-4 flex flex-wrap items-center gap-x-2 gap-y-3 px-1">
            <h1 class="mr-auto text-2xl font-bold sm:text-3xl">{{ formatMonth(month) }}</h1>
            <div class="flex items-center">
            <button type="button" class="flex size-11 items-center justify-center rounded-full hover:bg-surface" aria-label="Voriger Monat" @click="go(-1)"><ChevronLeft class="size-5" aria-hidden="true" /></button>
            <button type="button" class="btn btn-quiet" @click="router.get(base)">Heute</button>
            <button type="button" class="flex size-11 items-center justify-center rounded-full hover:bg-surface" aria-label="Nächster Monat" @click="go(1)"><ChevronRight class="size-5" aria-hidden="true" /></button>
            </div>
            <button type="button" class="btn btn-primary w-full sm:w-auto" @click="dialog = { event: null }"><Plus class="size-5" aria-hidden="true" /> Termin</button>
        </div>

        <div class="grid gap-4 lg:grid-cols-[1fr_20rem]">
            <div class="card self-start p-2 sm:p-3">
                <div class="grid grid-cols-7 text-center text-xs font-semibold text-muted" aria-hidden="true">
                    <span v-for="name in ['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So']" :key="name" class="py-2">{{ name }}</span>
                </div>
                <div class="grid grid-cols-7 gap-0.5">
                    <button
                        v-for="day in days"
                        :key="day.key"
                        type="button"
                        class="flex min-h-13 min-w-0 flex-col items-center gap-0.5 rounded-xl p-1 text-left hover:bg-canvas aria-pressed:bg-canvas aria-pressed:ring-2 aria-pressed:ring-accent md:min-h-24 md:items-stretch"
                        :aria-pressed="day.key === selected"
                        :aria-label="label(day)"
                        @click="selected = day.key"
                    >
                        <span class="flex size-7 items-center justify-center rounded-full text-sm tabular-nums" :class="day.key === today ? 'bg-accent font-bold text-white' : day.inMonth ? '' : 'text-muted'">{{ day.number }}</span>
                        <span class="flex gap-0.5 md:hidden">
                            <span v-for="entry in day.birthdays.slice(0, 1)" :key="`b${entry.member_id}`" class="size-1.5 rounded-full bg-ink" />
                            <span v-for="event in day.events.slice(0, 3)" :key="event.id" class="size-1.5 rounded-full bg-accent" />
                        </span>
                        <span class="hidden min-w-0 flex-col gap-0.5 text-xs md:flex">
                            <span v-for="entry in day.birthdays.slice(0, 2)" :key="`b${entry.member_id}`" class="flex items-center gap-1 truncate px-1 font-semibold"><Cake class="size-3 shrink-0" aria-hidden="true" />{{ entry.name }}</span>
                            <span v-for="event in day.events.slice(0, 2)" :key="event.id" class="truncate rounded-md bg-accent px-1.5 py-0.5 text-white">{{ event.title }}</span>
                            <span v-if="day.events.length > 2" class="px-1 text-muted">und {{ day.events.length - 2 }} weitere</span>
                        </span>
                    </button>
                </div>
            </div>

            <div class="space-y-4">
                <section class="card" aria-live="polite">
                    <h2 class="text-lg font-bold">{{ relativeDay(selected) }}</h2>
                    <p v-if="!dayEvents.length && !dayBirthdays.length" class="mt-2 text-muted">Nichts eingetragen.</p>
                    <ul class="mt-2 divide-y divide-line">
                        <li v-for="entry in dayBirthdays" :key="`b${entry.member_id}`" class="flex items-center gap-2 py-2.5 font-semibold"><Cake class="size-5 text-accent" aria-hidden="true" /> {{ entry.name }} wird {{ entry.age }}</li>
                        <li v-for="event in dayEvents" :key="event.id" class="flex items-start gap-2 py-2.5">
                            <div class="min-w-0 flex-1">
                                <p class="font-semibold break-words">{{ event.title }}</p>
                                <p class="text-sm text-muted">{{ eventTime(event) }}</p>
                                <p v-if="event.location" class="flex items-center gap-1 text-sm text-muted"><MapPin class="size-3.5 shrink-0" aria-hidden="true" />{{ event.location }}</p>
                                <p v-if="event.description" class="mt-1 text-sm break-words whitespace-pre-wrap">{{ event.description }}</p>
                                <p v-if="event.creator" class="mt-1 text-xs text-muted">Eingetragen von {{ event.creator }}</p>
                            </div>
                            <button v-if="event.can_edit" type="button" class="flex size-11 shrink-0 items-center justify-center rounded-full hover:bg-canvas" :aria-label="`${event.title} bearbeiten`" @click="dialog = { event }"><Pencil class="size-4" aria-hidden="true" /></button>
                        </li>
                    </ul>
                </section>
                <section v-if="agenda.length" class="card">
                    <h2 class="text-lg font-bold">Demnächst</h2>
                    <ul class="mt-2 divide-y divide-line">
                        <li v-for="entry in agenda" :key="entry.key" class="py-2.5">
                            <p class="flex items-center gap-1.5 font-medium"><Cake v-if="entry.cake" class="size-4 shrink-0 text-accent" aria-hidden="true" />{{ entry.title }}</p>
                            <p class="text-sm text-muted">{{ relativeDay(entry.date) }}, {{ entry.detail }}</p>
                        </li>
                    </ul>
                </section>
            </div>
        </div>
        <EventDialog v-if="dialog" :base="base" :day="selected" :event="dialog.event" @close="dialog = null" />
    </div>
</template>
