<script setup lang="ts">
import { http } from '@/lib/http';
import { isIos } from '@/lib/install';
import type { GalleryItem } from '@/types';
import { Download, X } from '@lucide/vue';
import { computed, onBeforeUnmount, ref, shallowRef } from 'vue';

const props = defineProps<{ name: string; base: string; items: GalleryItem[]; hasMore: boolean }>();

/** So viele Fotos gehen am iPhone auf einmal an das Teilen-Menü, mehr belastet den Speicher zu sehr. */
const BATCH = 30;

const running = ref(false);
const done = ref(0);
const total = ref(0);
const failed = ref(0);
const message = ref('');
const problem = ref(false);
/** Fertig geladene Fotos, die auf den nächsten Tipp warten. */
const batch = shallowRef<{ files: File[]; from: number; to: number } | null>(null);
let queue: GalleryItem[] = [];
let abort = new AbortController();
onBeforeUnmount(() => abort.abort());

const label = computed(() => {
    const { files, from, to } = batch.value!;
    if (total.value > BATCH) return `Fotos ${from} bis ${to} sichern`;
    return files.length === 1 ? '1 Foto sichern' : `${files.length} Fotos sichern`;
});

function finish(text = '', isProblem = false) {
    running.value = false;
    batch.value = null;
    queue = [];
    message.value = text;
    problem.value = isProblem;
}
function cancel() {
    abort.abort();
    finish();
}
function complete() {
    if (failed.value) {
        finish(`${failed.value} von ${total.value} Fotos konnten nicht geladen werden. Bitte versuche es noch einmal.`, true);
    } else {
        finish(isIos() ? 'Alle Fotos übergeben.' : 'Fertig. Die Fotos liegen in deinen Downloads.');
    }
}

/** Das Album wird seitenweise angezeigt, heruntergeladen wird es immer ganz. */
async function allItems(signal: AbortSignal): Promise<GalleryItem[]> {
    const list = new Map(props.items.map((item) => [item.id, item]));
    let last = props.items.at(-1)!.id;
    let more = props.hasMore;
    while (more && !signal.aborted) {
        const next = await http<{ photos: GalleryItem[]; has_more: boolean }>('GET', `${props.base}/aeltere?before=${last}`);
        next.photos.forEach((item) => list.set(item.id, item));
        last = next.photos.at(-1)?.id ?? last;
        more = next.has_more && next.photos.length > 0;
    }
    return [...list.values()].filter((item) => item.photo);
}

async function load(item: GalleryItem, number: number, signal: AbortSignal): Promise<File | null> {
    try {
        const response = await fetch(item.photo!.url, { credentials: 'same-origin', signal });
        const blob = await response.blob();
        if (!response.ok || !blob.type.startsWith('image/')) return null;
        const album = props.name.replace(/[\\/:*?"<>|\p{Cc}\s]+/gu, ' ').trim() || 'Album';
        const extension = blob.type === 'image/jpeg' ? 'jpg' : blob.type.slice('image/'.length);
        const digits = Math.max(2, String(total.value).length);
        return new File([blob], `${album} ${String(number).padStart(digits, '0')}.${extension}`, { type: blob.type });
    } catch {
        return null;
    }
}

function save(file: File) {
    const link = document.createElement('a');
    link.href = URL.createObjectURL(file);
    link.download = file.name;
    document.body.append(link);
    link.click();
    link.remove();
    setTimeout(() => URL.revokeObjectURL(link.href), 60_000);
}

async function start() {
    abort = new AbortController();
    const { signal } = abort;
    running.value = true;
    message.value = '';
    done.value = failed.value = total.value = 0;
    try {
        const items = await allItems(signal);
        if (signal.aborted) return;
        queue = items;
        total.value = items.length;
    } catch (error) {
        if (!signal.aborted) finish((error as Error).message, true);
        return;
    }
    await next(signal);
}

async function next(signal: AbortSignal) {
    // Nur am iPhone führt der Weg in die Fotos-App über das Teilen-Menü.
    const share = isIos() && typeof navigator.canShare === 'function';
    const files: File[] = [];
    const from = done.value + 1;
    while (queue.length && (!share || done.value - from + 1 < BATCH)) {
        const file = await load(queue[0], done.value + 1, signal);
        if (signal.aborted) return;
        queue.shift();
        done.value++;
        if (!file) {
            failed.value++;
        } else if (share && navigator.canShare({ files: [file] })) {
            files.push(file);
        } else {
            save(file);
            // Zu schnell hintereinander verwirft der Browser einzelne Downloads.
            await new Promise((resolve) => setTimeout(resolve, 250));
            if (signal.aborted) return;
        }
    }
    if (files.length) batch.value = { files, from, to: done.value };
    else if (queue.length) await next(signal);
    else complete();
}

/** Das Teilen-Menü öffnet sich nur direkt nach einem Tipp, deshalb der eigene Schritt. */
async function shareBatch() {
    const { signal } = abort;
    try {
        await navigator.share({ files: batch.value!.files });
    } catch (error) {
        // Beim Abbrechen im Menü bleibt der Knopf stehen.
        if (!signal.aborted && (error as Error).name !== 'AbortError') {
            message.value = 'Das Teilen-Menü ließ sich nicht öffnen. Bitte tippe noch einmal.';
            problem.value = true;
        }
        return;
    }
    if (signal.aborted) return;
    message.value = '';
    batch.value = null;
    if (queue.length) await next(signal);
    else complete();
}
</script>

<template>
    <div class="mb-4 px-1">
        <div class="flex flex-wrap items-center gap-2">
            <button v-if="!running" type="button" class="btn btn-quiet" @click="start"><Download class="size-5" aria-hidden="true" /> Album herunterladen</button>
            <button v-else-if="batch" type="button" class="btn btn-primary" @click="shareBatch"><Download class="size-5" aria-hidden="true" /> {{ label }}</button>
            <button v-else type="button" class="btn btn-quiet" disabled>{{ total ? `${done} von ${total} geladen` : 'Wird vorbereitet' }}</button>
            <button v-if="running" type="button" class="flex size-11 items-center justify-center rounded-full hover:bg-line" aria-label="Herunterladen abbrechen" @click="cancel"><X class="size-5" aria-hidden="true" /></button>
        </div>
        <p v-if="batch" class="mt-2 text-sm text-muted">Tippe auf den Knopf und wähle im Menü „Bilder sichern“. Dann liegen sie in deiner Fotos-App.</p>
        <p v-else-if="running && !isIos()" class="mt-2 text-sm text-muted">Fragt dein Browser nach mehreren Downloads, erlaube sie bitte.</p>
        <p class="text-sm" :class="[problem ? 'text-danger' : 'text-muted', { 'mt-2': message }]" role="status">{{ message }}</p>
    </div>
</template>
