<script setup lang="ts">
import { PHOTO_TYPES, VIDEO_TYPES } from '@/lib/image';
import type { Message } from '@/types';
import { usePage } from '@inertiajs/vue3';
import { ImagePlus, Check, Eye, LoaderCircle, Pencil, SendHorizontal, X } from '@lucide/vue';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';

const props = defineProps<{
    send: (body: string, photos: File[], once: boolean) => Promise<void>;
    placeholder: string;
    draft?: string | null;
    /** Eigene Nachricht, deren Text gerade geändert wird */
    editing: Message | null;
    save: (body: string) => Promise<void>;
}>();
const emit = defineEmits<{ cancel: [] }>();
const MAX_PHOTOS = 6;
const TYPES = `${PHOTO_TYPES},${VIDEO_TYPES}`;
const maxVideo = usePage().props.video_mb;
const isVideo = (file: File) => file.type.startsWith('video/');

const body = ref(props.draft ?? '');
const photos = ref<{ file: File; preview: string }[]>([]);
const once = ref(false);
const sending = ref(false);
const error = ref('');
const textarea = ref<HTMLTextAreaElement>();
const input = ref<HTMLInputElement>();

const empty = computed(() => !body.value.trim() && !(props.editing ? props.editing.photos : photos.value).length);

// Ein angefangener Text wartet, bis das Bearbeiten fertig ist.
let waiting = '';
watch(
    () => props.editing,
    async (message, before) => {
        if (!before) waiting = body.value;
        body.value = message ? (message.body ?? '') : waiting;
        error.value = '';
        await nextTick();
        resize();
        textarea.value?.focus();
    },
);

function resize() {
    const element = textarea.value;
    if (!element) return;
    element.style.height = 'auto';
    element.style.height = `${Math.min(element.scrollHeight, 160)}px`;
}

function add(files: Iterable<File>) {
    error.value = '';
    for (const file of files) {
        if (!TYPES.split(',').includes(file.type)) {
            error.value = 'Hier gehen nur Fotos, GIFs und Videos (MP4 oder MOV).';
        } else if (isVideo(file) && file.size > maxVideo * 1024 * 1024) {
            error.value = `Das Video ist zu groß. Höchstens ${maxVideo} MB gehen.`;
        } else if (isVideo(file) && photos.value.some((photo) => isVideo(photo.file))) {
            error.value = 'Höchstens ein Video in einer Nachricht.';
        } else if (photos.value.length >= MAX_PHOTOS) {
            error.value = `Höchstens ${MAX_PHOTOS} Dateien in einer Nachricht.`;
        } else {
            photos.value.push({ file, preview: URL.createObjectURL(file) });
        }
    }
}

function onPick(event: Event) {
    const target = event.target as HTMLInputElement;
    add(target.files ?? []);
    target.value = '';
}

// Auch GIFs aus der Handytastatur und Bilder aus der Zwischenablage
function onPaste(event: ClipboardEvent) {
    const files = [...(event.clipboardData?.files ?? [])];
    if (files.length && !props.editing) {
        event.preventDefault();
        add(files);
    }
}

function remove(index: number) {
    URL.revokeObjectURL(photos.value[index].preview);
    photos.value.splice(index, 1);
    if (!photos.value.length) once.value = false;
}

function onEnter(event: KeyboardEvent) {
    // Am Handy macht Enter einen Zeilenumbruch, gesendet wird mit dem Knopf.
    if (event.shiftKey || event.isComposing || window.matchMedia('(pointer: coarse)').matches) return;
    event.preventDefault();
    submit();
}

async function submit() {
    const text = body.value.trim();
    if (sending.value || empty.value) return;
    if (props.editing && text === (props.editing.body ?? '')) {
        emit('cancel');
        return;
    }
    sending.value = true;
    error.value = '';
    try {
        if (props.editing) {
            await props.save(text);
            return;
        }
        await props.send(
            text,
            photos.value.map((photo) => photo.file),
            once.value,
        );
        photos.value.forEach((photo) => URL.revokeObjectURL(photo.preview));
        photos.value = [];
        once.value = false;
        body.value = '';
        await nextTick();
        resize();
    } catch (exception) {
        error.value = exception instanceof Error ? exception.message : 'Das hat nicht geklappt.';
    } finally {
        sending.value = false;
        await nextTick();
        textarea.value?.focus();
    }
}

onMounted(() => {
    if (!props.draft) return;
    resize();
    textarea.value?.focus();
    textarea.value?.setSelectionRange(body.value.length, body.value.length);
});
onBeforeUnmount(() => photos.value.forEach((photo) => URL.revokeObjectURL(photo.preview)));
</script>

<template>
    <form class="border-t border-line bg-surface px-2 py-2 sm:px-4" @submit.prevent="submit">
        <p v-if="error" class="px-2 pb-2 text-sm text-danger" role="alert">{{ error }}</p>
        <div v-if="editing" class="flex items-center gap-2 pl-2 text-sm font-semibold">
            <Pencil class="size-4 text-accent" aria-hidden="true" /> <span class="mr-auto">Nachricht bearbeiten</span>
            <button type="button" class="flex size-11 items-center justify-center rounded-full hover:bg-canvas" aria-label="Bearbeiten abbrechen" @click="emit('cancel')"><X class="size-5" aria-hidden="true" /></button>
        </div>
        <ul v-else-if="photos.length" class="flex gap-2 overflow-x-auto px-1 pb-2">
            <li v-for="(photo, index) in photos" :key="photo.preview" class="relative shrink-0">
                <video v-if="isVideo(photo.file)" :src="`${photo.preview}#t=0.1`" preload="metadata" muted playsinline aria-label="Ausgewähltes Video" class="size-20 rounded-xl bg-ink object-cover" />
                <img v-else :src="photo.preview" alt="Ausgewähltes Foto" class="size-20 rounded-xl object-cover" />
                <button type="button" class="absolute top-0.5 right-0.5 flex size-8 items-center justify-center rounded-full bg-ink/80 text-white" :aria-label="isVideo(photo.file) ? 'Video entfernen' : 'Foto entfernen'" @click="remove(index)">
                    <X class="size-4" aria-hidden="true" />
                </button>
            </li>
        </ul>
        <div v-if="photos.length && !editing" class="flex flex-wrap items-center gap-x-3 px-1 pb-2 text-sm">
            <button
                type="button"
                class="flex min-h-11 items-center gap-2 rounded-full border-2 px-4 font-semibold disabled:opacity-60"
                :class="once ? 'border-accent bg-accent text-white' : 'border-line text-muted hover:bg-canvas'"
                :aria-pressed="once"
                :disabled="sending"
                @click="once = !once"
            >
                <Eye class="size-4.5" aria-hidden="true" /> Einmal ansehen
            </button>
            <p v-if="sending && photos.some((photo) => isVideo(photo.file))" class="text-muted" role="status">Das Video wird hochgeladen …</p>
            <p v-else-if="once" class="text-muted">Danach wird es gelöscht.</p>
        </div>
        <div class="flex items-end gap-1.5">
            <input ref="input" type="file" :accept="TYPES" multiple class="hidden" @change="onPick" />
            <button v-if="!editing" type="button" class="flex size-11 shrink-0 items-center justify-center rounded-full text-muted hover:bg-canvas" aria-label="Fotos oder Videos anhängen" @click="input?.click()">
                <ImagePlus class="size-6" aria-hidden="true" />
            </button>
            <textarea
                ref="textarea"
                v-model="body"
                rows="1"
                maxlength="4000"
                :placeholder="placeholder"
                :aria-label="placeholder"
                class="min-h-11 min-w-0 flex-1 resize-none rounded-[1.375rem] bg-canvas px-4 py-2.5 text-base leading-6"
                @input="resize"
                @paste="onPaste"
                @keydown.enter="onEnter"
                @keydown.esc="editing && emit('cancel')"
            />
            <button type="submit" class="flex size-11 shrink-0 items-center justify-center rounded-full bg-accent text-white disabled:opacity-40" :disabled="sending || empty" :aria-label="editing ? 'Änderung speichern' : 'Senden'">
                <LoaderCircle v-if="sending" class="size-5 animate-spin" aria-hidden="true" />
                <Check v-else-if="editing" class="size-5" aria-hidden="true" />
                <SendHorizontal v-else class="size-5" aria-hidden="true" />
            </button>
        </div>
    </form>
</template>
