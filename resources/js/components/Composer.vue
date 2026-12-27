<script setup lang="ts">
import { PHOTO_TYPES } from '@/lib/image';
import { ImagePlus, LoaderCircle, SendHorizontal, X } from '@lucide/vue';
import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue';

const props = defineProps<{ send: (body: string, photos: File[]) => Promise<void>; placeholder: string; draft?: string | null }>();
const MAX_PHOTOS = 6;

const body = ref(props.draft ?? '');
const photos = ref<{ file: File; preview: string }[]>([]);
const sending = ref(false);
const error = ref('');
const textarea = ref<HTMLTextAreaElement>();
const input = ref<HTMLInputElement>();

function resize() {
    const element = textarea.value;
    if (!element) return;
    element.style.height = 'auto';
    element.style.height = `${Math.min(element.scrollHeight, 160)}px`;
}

function add(files: Iterable<File>) {
    error.value = '';
    for (const file of files) {
        if (!PHOTO_TYPES.split(',').includes(file.type)) {
            error.value = 'Hier gehen nur Fotos und GIFs.';
        } else if (photos.value.length >= MAX_PHOTOS) {
            error.value = `Höchstens ${MAX_PHOTOS} Fotos in einer Nachricht.`;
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
    if (files.length) {
        event.preventDefault();
        add(files);
    }
}

function remove(index: number) {
    URL.revokeObjectURL(photos.value[index].preview);
    photos.value.splice(index, 1);
}

function onEnter(event: KeyboardEvent) {
    // Am Handy macht Enter einen Zeilenumbruch, gesendet wird mit dem Knopf.
    if (event.shiftKey || event.isComposing || window.matchMedia('(pointer: coarse)').matches) return;
    event.preventDefault();
    submit();
}

async function submit() {
    const text = body.value.trim();
    if (sending.value || (!text && photos.value.length === 0)) return;
    sending.value = true;
    error.value = '';
    try {
        await props.send(
            text,
            photos.value.map((photo) => photo.file),
        );
        photos.value.forEach((photo) => URL.revokeObjectURL(photo.preview));
        photos.value = [];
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
        <ul v-if="photos.length" class="flex gap-2 overflow-x-auto px-1 pb-2">
            <li v-for="(photo, index) in photos" :key="photo.preview" class="relative shrink-0">
                <img :src="photo.preview" alt="Ausgewähltes Foto" class="size-20 rounded-xl object-cover" />
                <button type="button" class="absolute top-0.5 right-0.5 flex size-8 items-center justify-center rounded-full bg-ink/80 text-white" aria-label="Foto entfernen" @click="remove(index)">
                    <X class="size-4" aria-hidden="true" />
                </button>
            </li>
        </ul>
        <div class="flex items-end gap-1.5">
            <input ref="input" type="file" :accept="PHOTO_TYPES" multiple class="hidden" @change="onPick" />
            <button type="button" class="flex size-11 shrink-0 items-center justify-center rounded-full text-muted hover:bg-canvas" aria-label="Fotos oder GIFs anhängen" @click="input?.click()">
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
            />
            <button type="submit" class="flex size-11 shrink-0 items-center justify-center rounded-full bg-accent text-white disabled:opacity-40" :disabled="sending || (!body.trim() && !photos.length)" aria-label="Senden">
                <LoaderCircle v-if="sending" class="size-5 animate-spin" aria-hidden="true" />
                <SendHorizontal v-else class="size-5" aria-hidden="true" />
            </button>
        </div>
    </form>
</template>
