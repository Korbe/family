<script setup lang="ts">
import { dayKey, pad } from '@/lib/dates';
import type { CalendarEvent } from '@/types';
import { router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Field from './Field.vue';
import Modal from './Modal.vue';

const props = defineProps<{ base: string; day: string; event: CalendarEvent | null }>();
const emit = defineEmits<{ close: [] }>();

const event = props.event;
const timeOf = (iso: string) => `${pad(new Date(iso).getHours())}:${pad(new Date(iso).getMinutes())}`;
const timed = event && !event.all_day;

const form = useForm({
    title: event?.title ?? '',
    location: event?.location ?? '',
    description: event?.description ?? '',
    all_day: event?.all_day ?? false,
    start_day: event ? (event.all_day ? event.starts_at : dayKey(new Date(event.starts_at))) : props.day,
    start_time: timed ? timeOf(event.starts_at) : '18:00',
    end_day: event ? (event.all_day ? event.ends_at : dayKey(new Date(event.ends_at))) : props.day,
    end_time: timed ? timeOf(event.ends_at) : '19:00',
});
const errors = computed(() => form.errors as Record<string, string | undefined>);
const confirming = ref(false);

function onStartDay(value: string | null | undefined) {
    form.start_day = value ?? '';
    if (form.end_day < form.start_day) form.end_day = form.start_day;
}

// Uhrzeiten gelten in der Zeitzone des Geräts und reisen als UTC zum Server.
const toUtc = (day: string, time: string) => {
    const date = new Date(`${day}T${time}`);
    return Number.isNaN(date.getTime()) ? '' : date.toISOString();
};

function save() {
    form.transform((data) => ({
        title: data.title,
        location: data.location,
        description: data.description,
        all_day: data.all_day,
        starts_at: data.all_day ? data.start_day : toUtc(data.start_day, data.start_time),
        ends_at: data.all_day ? data.end_day : toUtc(data.end_day, data.end_time),
    }));
    const options = { preserveScroll: true, preserveState: true, onSuccess: () => emit('close') };
    if (event) form.put(`${props.base}/${event.id}`, options);
    else form.post(props.base, options);
}

function remove() {
    router.delete(`${props.base}/${event!.id}`, { preserveScroll: true, preserveState: true, onSuccess: () => emit('close') });
}
</script>

<template>
    <Modal :title="event ? 'Termin bearbeiten' : 'Neuer Termin'" @close="emit('close')">
        <form class="space-y-4" @submit.prevent="save">
            <Field v-model="form.title" label="Titel" maxlength="120" required autofocus :error="errors.title" />
            <label class="flex min-h-11 items-center gap-3 font-medium">
                <input v-model="form.all_day" type="checkbox" class="size-5 accent-accent" /> Ganztägig
            </label>
            <div class="grid gap-3" :class="form.all_day ? '' : 'grid-cols-[1.4fr_1fr]'">
                <Field :model-value="form.start_day" label="Beginn" type="date" required :error="errors.starts_at" @update:model-value="onStartDay" />
                <Field v-if="!form.all_day" v-model="form.start_time" label="Uhrzeit" type="time" required />
                <Field v-model="form.end_day" label="Ende" type="date" required :min="form.start_day" :error="errors.ends_at" />
                <Field v-if="!form.all_day" v-model="form.end_time" label="Uhrzeit" type="time" required />
            </div>
            <Field v-model="form.location" label="Ort (freiwillig)" maxlength="160" :error="errors.location" />
            <Field v-model="form.description" label="Notiz (freiwillig)" multiline maxlength="2000" :error="errors.description" />
            <div class="flex flex-wrap justify-between gap-3 pt-2">
                <button v-if="event" type="button" class="btn btn-danger" @click="confirming ? remove() : (confirming = true)">
                    {{ confirming ? 'Wirklich löschen' : 'Löschen' }}
                </button>
                <button type="submit" class="btn btn-primary ml-auto" :disabled="form.processing">Termin speichern</button>
            </div>
        </form>
    </Modal>
</template>
