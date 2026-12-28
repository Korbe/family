<script setup lang="ts">
import AlbumDownload from '@/components/AlbumDownload.vue';
import Field from '@/components/Field.vue';
import Lightbox from '@/components/Lightbox.vue';
import Modal from '@/components/Modal.vue';
import { formatDate, dayKey } from '@/lib/dates';
import { http } from '@/lib/http';
import { PHOTO_TYPES, shrinkPhoto } from '@/lib/image';
import { usePhotoDrag } from '@/lib/drag';
import type { Album, GalleryItem, Photo } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { ArrowLeft, ArrowRight, FolderPlus, ImagePlus, Images, Pencil } from '@lucide/vue';
import { computed, onBeforeUnmount, ref, shallowRef, watch } from 'vue';

const props = defineProps<{ photos: GalleryItem[]; has_more: boolean; albums: Album[]; album_id: number | null }>();
const page = usePage();
const base = `/familie/${page.props.family!.id}/galerie`;

const items = shallowRef(props.photos.filter((item) => item.photo));
const albums = ref(props.albums);
watch(() => props.albums, (value) => (albums.value = value));
const album = computed(() => albums.value.find((entry) => entry.id === props.album_id) ?? null);
const hasMore = ref(props.has_more);
const loading = ref(false);
const input = ref<HTMLInputElement>();
const progress = ref<{ done: number; total: number } | null>(null);
const errors = ref<string[]>([]);
const openIndex = ref<number | null>(null);
const caption = ref('');
const confirming = ref(false);
const saving = ref(false);
let disposed = false;
onBeforeUnmount(() => (disposed = true));

const photos = computed(() => items.value.map((item) => item.photo as Photo));
const current = computed(() => (openIndex.value === null ? null : (items.value[openIndex.value] ?? null)));
watch(current, (item) => {
    caption.value = item?.caption ?? '';
    confirming.value = false;
});

const hint = ref(false);

async function upload(event: Event) {
    hint.value = false;
    const target = event.target as HTMLInputElement;
    const files = [...(target.files ?? [])];
    target.value = '';
    errors.value = [];
    progress.value = { done: 0, total: files.length };
    for (const file of files) {
        if (disposed) return;
        try {
            const data = new FormData();
            data.append('photo', await shrinkPhoto(file));
            if (props.album_id) data.append('album_id', String(props.album_id));
            const item = await http<GalleryItem>('POST', base, data);
            items.value = [item, ...items.value];
        } catch (error) {
            errors.value.push(`${file.name}: ${(error as Error).message}`);
        }
        progress.value.done++;
    }
    progress.value = null;
    if (props.album_id) router.reload({ only: ['albums'] });
}

async function more() {
    loading.value = true;
    try {
        const next = await http<{ photos: GalleryItem[]; has_more: boolean }>('GET', `${base}/aeltere?before=${items.value.at(-1)!.id}`);
        // Wurde inzwischen umsortiert, kann ein Foto schon da sein.
        const known = new Set(items.value.map((item) => item.id));
        items.value = [...items.value, ...next.photos.filter((item) => item.photo && !known.has(item.id))];
        hasMore.value = next.has_more;
    } catch (error) {
        errors.value = [(error as Error).message];
    } finally {
        loading.value = false;
    }
}

const options = { preserveState: true, preserveScroll: true, onStart: () => (saving.value = true), onFinish: () => (saving.value = false) };

function saveCaption() {
    const item = current.value!;
    const text = caption.value.trim() || null;
    router.put(`${base}/${item.id}`, { caption: text }, {
        ...options,
        onSuccess: () => (items.value = items.value.map((entry) => (entry.id === item.id ? { ...entry, caption: text } : entry))),
    });
}
function remove() {
    const item = current.value!;
    router.delete(`${base}/${item.id}`, {
        ...options,
        onSuccess: () => {
            openIndex.value = null;
            items.value = items.value.filter((entry) => entry.id !== item.id);
        },
    });
}

// Nacheinander speichern, damit schnelles Umsortieren in der richtigen Reihenfolge ankommt.
let queue: Promise<void> = Promise.resolve();
function place(id: number, albumId: number | null, after: number | null, before: GalleryItem[]) {
    errors.value = [];
    queue = queue.then(async () => {
        try {
            albums.value = (await http<{ albums: Album[] }>('PUT', `${base}/${id}/platz`, { album_id: albumId, after })).albums;
        } catch (error) {
            openIndex.value = null;
            items.value = before;
            errors.value = [(error as Error).message];
        }
    });
}
function reorder(id: number, to: number) {
    const list = [...items.value];
    const [item] = list.splice(list.findIndex((entry) => entry.id === id), 1);
    list.splice(to, 0, item);
    items.value = list;
}
function saveOrder(id: number, before: GalleryItem[]) {
    const index = items.value.findIndex((entry) => entry.id === id);
    if (before[index]?.id !== id) place(id, props.album_id, items.value[index - 1]?.id ?? null, before);
}
function moveToAlbum(id: number, albumId: number | null, before: GalleryItem[]) {
    openIndex.value = null;
    items.value = before.filter((entry) => entry.id !== id);
    place(id, albumId, null, before);
}
/** Gleichwertig zum Ziehen, für Tastatur und Vorlesehilfen. */
function nudge(by: number) {
    const before = items.value;
    const { id } = current.value!;
    const to = openIndex.value! + by;
    reorder(id, to);
    openIndex.value = to;
    saveOrder(id, before);
}

let snapshot: GalleryItem[] = [];
const drag = usePhotoDrag({
    over: (id, target) => reorder(id, items.value.findIndex((entry) => entry.id === target)),
    drop: (id, target) => (target === null ? saveOrder(id, snapshot) : moveToAlbum(id, Number(target) || null, snapshot)),
    cancel: () => (items.value = snapshot),
});
const { dragged, point, album: dropAlbum } = drag;
function press(event: PointerEvent, id: number) {
    if (!dragged.value) snapshot = items.value;
    drag.press(event, id);
}

const creating = ref(false);
const editing = ref(false);
const deleting = ref(false);
const newAlbum = useForm({ name: '' });
const rename = useForm({ name: '' });
function createAlbum() {
    newAlbum.post(`${base}/alben`, {
        preserveScroll: true,
        onSuccess: () => {
            newAlbum.reset();
            creating.value = false;
        },
    });
}
function editAlbum() {
    rename.name = album.value!.name;
    deleting.value = false;
    editing.value = !editing.value;
}
const albumUrl = computed(() => `${base}/alben/${props.album_id}`);
const chip = 'flex min-h-14 max-w-full items-center gap-2.5 rounded-2xl border-2 bg-surface py-1.5 pr-4 pl-1.5 text-left hover:border-line aria-[current]:border-accent';
</script>

<template>
    <Head :title="album?.name ?? 'Galerie'" />
    <div class="mx-auto max-w-6xl p-3 sm:p-6">
        <div class="mb-4 flex items-center justify-between gap-3 px-1">
            <div class="flex min-w-0 items-center gap-1">
                <h1 class="truncate text-2xl font-bold sm:text-3xl">{{ album?.name ?? 'Galerie' }}</h1>
                <button v-if="album?.can_edit" type="button" class="flex size-11 shrink-0 items-center justify-center rounded-full text-muted hover:bg-line" aria-label="Album bearbeiten" :aria-expanded="editing" @click="editAlbum"><Pencil class="size-5" aria-hidden="true" /></button>
            </div>
            <input ref="input" type="file" :accept="PHOTO_TYPES" multiple class="hidden" @change="upload" />
            <button type="button" class="btn btn-primary shrink-0" :disabled="progress !== null" @click="hint = true">
                <ImagePlus class="size-5" aria-hidden="true" /> {{ progress ? `${progress.done} von ${progress.total}` : 'Fotos hochladen' }}
            </button>
        </div>
        <ul v-if="errors.length" class="card mb-4 text-sm text-danger" role="alert"><li v-for="error in errors" :key="error">{{ error }}</li></ul>

        <form v-if="editing && album" class="card mb-4 space-y-4" @submit.prevent="rename.put(albumUrl, { preserveScroll: true, onSuccess: () => (editing = false) })">
            <Field v-model="rename.name" label="Name des Albums" maxlength="80" required :error="rename.errors.name" />
            <div class="flex flex-wrap gap-3">
                <button type="submit" class="btn btn-primary" :disabled="rename.processing">Speichern</button>
                <button type="button" class="btn btn-danger" @click="deleting ? router.delete(albumUrl) : (deleting = true)">{{ deleting ? 'Wirklich löschen' : 'Album löschen' }}</button>
            </div>
            <p v-if="deleting" class="text-sm text-muted">Die Fotos bleiben erhalten und kommen zurück in die Galerie.</p>
        </form>

        <!-- Beim Ziehen bleiben die Alben oben sichtbar, damit sie immer erreichbar sind. -->
        <nav aria-label="Alben" class="mb-4 flex flex-wrap gap-2" :class="{ 'sticky top-0 z-10 rounded-2xl bg-canvas py-2': dragged }">
            <Link
                v-if="albums.length"
                :href="base"
                draggable="false"
                :data-album="album_id === null ? undefined : 0"
                :aria-current="album_id === null ? 'page' : undefined"
                :class="[chip, dropAlbum === '0' ? 'border-accent ring-4 ring-accent/25' : 'border-transparent']"
            >
                <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-canvas"><Images class="size-5" aria-hidden="true" /></span>
                <span class="font-semibold">Galerie</span>
            </Link>
            <Link
                v-for="entry in albums"
                :key="entry.id"
                :href="`${base}/alben/${entry.id}`"
                draggable="false"
                :data-album="entry.id === album_id ? undefined : entry.id"
                :aria-current="entry.id === album_id ? 'page' : undefined"
                :class="[chip, dropAlbum === String(entry.id) ? 'border-accent ring-4 ring-accent/25' : 'border-transparent']"
            >
                <img v-if="entry.cover" :src="entry.cover" alt="" draggable="false" class="size-10 shrink-0 rounded-xl object-cover" />
                <span v-else class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-canvas"><Images class="size-5 text-muted" aria-hidden="true" /></span>
                <span class="min-w-0">
                    <span class="block max-w-40 truncate leading-tight font-semibold">{{ entry.name }}</span>
                    <span class="block text-xs text-muted">{{ entry.count === 1 ? '1 Foto' : `${entry.count} Fotos` }}</span>
                </span>
            </Link>
            <button type="button" class="flex min-h-14 items-center gap-2 rounded-2xl border-2 border-dashed border-line px-4 font-semibold text-muted hover:bg-surface" :aria-expanded="creating" @click="creating = !creating">
                <FolderPlus class="size-5" aria-hidden="true" /> Neues Album
            </button>
        </nav>
        <form v-if="creating" class="card mb-4 space-y-4" @submit.prevent="createAlbum">
            <Field v-model="newAlbum.name" label="Name des Albums" maxlength="80" required autofocus placeholder="Sommer am See" :error="newAlbum.errors.name" />
            <button type="submit" class="btn btn-primary" :disabled="newAlbum.processing">Album anlegen</button>
        </form>
        <p v-if="items.length > 1 || (items.length && albums.length)" class="mb-3 px-1 text-sm text-muted">
            <span class="pointer-coarse:hidden">Zieh Fotos an einen anderen Platz oder auf ein Album.</span>
            <span class="hidden pointer-coarse:inline">Halte ein Foto gedrückt, um es zu verschieben.</span>
        </p>

        <AlbumDownload v-if="album && items.length" :key="album.id" :name="album.name" :base="base" :items="items" :has-more="hasMore" />

        <div v-if="!items.length" class="py-20 text-center">
            <p class="font-display text-2xl font-bold">{{ album ? 'Das Album ist noch leer' : albums.length ? 'Alle Fotos sind in Alben' : 'Noch keine Fotos' }}</p>
            <p v-if="album" class="mt-2 text-muted">Lade hier Fotos hoch oder zieh sie in der Galerie auf das Album.</p>
            <p v-else class="mt-2 text-muted">Was hier liegt, sieht nur {{ page.props.family!.name }}.</p>
        </div>
        <ul class="grid grid-cols-3 gap-1 select-none [-webkit-touch-callout:none] sm:grid-cols-4 sm:gap-2 lg:grid-cols-5" @touchmove="drag.hold" @contextmenu="drag.hold">
            <li v-for="(item, index) in items" :key="item.id" :data-photo="item.id" :class="{ 'opacity-30': dragged?.id === item.id }" @pointerdown="press($event, item.id)">
                <button type="button" class="block w-full overflow-hidden rounded-lg sm:rounded-2xl" :aria-label="`${item.caption ?? 'Foto'} von ${item.author} öffnen`" @click="openIndex = index">
                    <img :src="item.photo!.thumb" alt="" loading="lazy" draggable="false" class="aspect-square w-full bg-line object-cover" />
                </button>
            </li>
        </ul>
        <div v-if="hasMore" class="mt-6 text-center"><button type="button" class="btn btn-quiet" :disabled="loading" @click="more">Ältere Fotos laden</button></div>

        <img
            v-if="dragged"
            :src="dragged.src"
            alt=""
            class="pointer-events-none fixed top-0 left-0 z-50 rounded-2xl object-cover shadow-2xl"
            :style="{
                width: `${Math.min(dragged.size, 140)}px`,
                height: `${Math.min(dragged.size, 140)}px`,
                transform: `translate(${point.x}px, ${point.y}px) translate(-50%, -50%) scale(${dropAlbum === null ? 1 : 0.55})`,
            }"
        />

        <Modal v-if="hint" title="Nur die schönsten Fotos" @close="hint = false">
            <p>Lade bitte nur wirklich ausgewählte Fotos hoch. So bleibt die Galerie schön und übersichtlich, ohne Müll.</p>
            <p class="mt-3 text-muted">Jeder in der Familie kann Fotos löschen, auch die von anderen.</p>
            <button type="button" class="btn btn-primary mt-5 w-full" @click="input?.click()"><ImagePlus class="size-5" aria-hidden="true" /> Fotos auswählen</button>
        </Modal>

        <Lightbox v-if="current" v-model="openIndex!" :photos="photos" @close="openIndex = null">
            <div class="mx-auto w-full max-w-2xl space-y-3 p-4">
                <p class="text-sm">{{ current.author }}, {{ formatDate(dayKey(new Date(current.created_at))) }}</p>
                <form v-if="current.can_edit" class="flex flex-wrap gap-2" @submit.prevent="saveCaption">
                    <input v-model="caption" maxlength="200" placeholder="Beschriftung" aria-label="Beschriftung" class="field min-w-0 flex-1 text-ink" @keydown.stop />
                    <button type="submit" class="btn btn-quiet text-ink" :disabled="saving">Speichern</button>
                </form>
                <p v-else-if="current.caption">{{ current.caption }}</p>
                <div class="flex flex-wrap items-center gap-2">
                    <select
                        v-if="albums.length"
                        class="field min-w-0 basis-full text-ink sm:flex-1 sm:basis-0"
                        aria-label="Album"
                        :value="album_id ?? 0"
                        @keydown.stop
                        @change="moveToAlbum(current.id, Number(($event.target as HTMLSelectElement).value) || null, items)"
                    >
                        <option :value="0">Ohne Album</option>
                        <option v-for="entry in albums" :key="entry.id" :value="entry.id">{{ entry.name }}</option>
                    </select>
                    <button type="button" class="btn flex-1 border border-white/60 px-3 hover:bg-white/15 sm:flex-none" :disabled="openIndex === 0" @click="nudge(-1)"><ArrowLeft class="size-5" aria-hidden="true" /> Nach vorne</button>
                    <button type="button" class="btn flex-1 border border-white/60 px-3 hover:bg-white/15 sm:flex-none" :disabled="openIndex === items.length - 1" @click="nudge(1)">Nach hinten <ArrowRight class="size-5" aria-hidden="true" /></button>
                    <button type="button" class="btn basis-full border border-white/60 px-3 hover:bg-white/15 sm:basis-auto" :disabled="saving" @click="confirming ? remove() : (confirming = true)">{{ confirming ? 'Wirklich löschen' : 'Löschen' }}</button>
                </div>
            </div>
        </Lightbox>
    </div>
</template>
