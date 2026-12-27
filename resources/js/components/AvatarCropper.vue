<script setup lang="ts">
import Modal from '@/components/Modal.vue';
import { ZoomIn, ZoomOut } from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

const props = defineProps<{ file: File; busy?: boolean; error?: string }>();
const emit = defineEmits<{ close: []; crop: [photo: File] }>();

const PREVIEW = 720;
const OUTPUT = 1024;

const canvas = ref<HTMLCanvasElement>();
const bitmap = ref<ImageBitmap>();
const failed = ref('');
const zoom = ref(1);
// Mitte des Ausschnitts in Bildpunkten des Originals
let centerX = 0;
let centerY = 0;

const shortEdge = computed(() => (bitmap.value ? Math.min(bitmap.value.width, bitmap.value.height) : 1));
// Nicht so nah heran, dass das Ergebnis unscharf wird.
const maxZoom = computed(() => Math.min(5, Math.max(1, shortEdge.value / 256)));
const side = () => shortEdge.value / zoom.value;
const clamp = (value: number, min: number, max: number) => Math.min(max, Math.max(min, value));

function paint(target: HTMLCanvasElement) {
    if (!bitmap.value) return;
    const context = target.getContext('2d')!;
    // Durchsichtige Bilder bekommen einen weißen Grund, JPEG würde sie sonst schwarz füllen.
    context.fillStyle = '#fff';
    context.fillRect(0, 0, target.width, target.height);
    context.imageSmoothingQuality = 'high';
    context.drawImage(bitmap.value, centerX - side() / 2, centerY - side() / 2, side(), side(), 0, 0, target.width, target.height);
}

function place(x: number, y: number) {
    if (!bitmap.value) return;
    const half = side() / 2;
    centerX = clamp(x, half, bitmap.value.width - half);
    centerY = clamp(y, half, bitmap.value.height - half);
    if (canvas.value) paint(canvas.value);
}

/** Der Bildpunkt unter (x, y) bleibt beim Zoomen an seinem Platz. x und y laufen von 0 bis 1. */
function zoomTo(value: number, x = 0.5, y = 0.5) {
    const before = side();
    zoom.value = clamp(value, 1, maxZoom.value);
    const change = before - side();
    place(centerX + (x - 0.5) * change, centerY + (y - 0.5) * change);
}

const pointers = new Map<number, { x: number; y: number }>();

function position(event: MouseEvent) {
    const box = canvas.value!.getBoundingClientRect();
    return { x: (event.clientX - box.left) / box.width, y: (event.clientY - box.top) / box.height };
}

function grip() {
    const all = [...pointers.values()];
    const x = all.reduce((sum, point) => sum + point.x, 0) / all.length;
    const y = all.reduce((sum, point) => sum + point.y, 0) / all.length;
    return { x, y, spread: all.length > 1 ? Math.hypot(all[0].x - all[1].x, all[0].y - all[1].y) : 0 };
}

function onDown(event: PointerEvent) {
    if (event.button !== 0 || pointers.size >= 2) return;
    canvas.value!.setPointerCapture(event.pointerId);
    pointers.set(event.pointerId, position(event));
}

function onMove(event: PointerEvent) {
    if (!pointers.has(event.pointerId)) return;
    const before = grip();
    pointers.set(event.pointerId, position(event));
    const now = grip();
    place(centerX - (now.x - before.x) * side(), centerY - (now.y - before.y) * side());
    if (before.spread > 0 && now.spread > 0) zoomTo((zoom.value * now.spread) / before.spread, now.x, now.y);
}

function onUp(event: PointerEvent) {
    pointers.delete(event.pointerId);
}

function onWheel(event: WheelEvent) {
    const { x, y } = position(event);
    zoomTo(zoom.value * Math.exp(-event.deltaY / 500), x, y);
}

function onKey(event: KeyboardEvent) {
    const step = side() / 20;
    const moves: Record<string, [number, number]> = { ArrowLeft: [-step, 0], ArrowRight: [step, 0], ArrowUp: [0, -step], ArrowDown: [0, step] };
    const move = moves[event.key];
    if (!move) return;
    event.preventDefault();
    place(centerX + move[0], centerY + move[1]);
}

async function apply() {
    const output = document.createElement('canvas');
    output.width = output.height = Math.min(OUTPUT, Math.round(side()));
    paint(output);
    const blob = await new Promise<Blob | null>((resolve) => output.toBlob(resolve, 'image/jpeg', 0.9));
    if (blob) emit('crop', new File([blob], 'profilbild.jpg', { type: 'image/jpeg' }));
    else failed.value = 'Das hat nicht geklappt. Bitte versuche es noch einmal.';
}

let closed = false;
onMounted(async () => {
    try {
        const loaded = await createImageBitmap(props.file, { imageOrientation: 'from-image' });
        if (closed) return loaded.close();
        bitmap.value = loaded;
        place(loaded.width / 2, loaded.height / 2);
    } catch {
        failed.value = 'Dieses Bild lässt sich nicht öffnen. Bitte nimm ein anderes.';
    }
});
onBeforeUnmount(() => {
    closed = true;
    bitmap.value?.close();
});
</script>

<template>
    <Modal title="Ausschnitt wählen" @close="emit('close')">
        <p class="text-muted">Verschieb das Bild, bis der Ausschnitt passt. Nur dieses Quadrat wird hochgeladen.</p>
        <div v-show="bitmap" class="relative mx-auto mt-4 aspect-square w-full max-w-[50dvh] overflow-hidden rounded-xl bg-line">
            <canvas
                ref="canvas"
                :width="PREVIEW"
                :height="PREVIEW"
                tabindex="0"
                role="img"
                aria-label="Ausschnitt des Profilbilds, mit den Pfeiltasten verschiebbar"
                class="block size-full cursor-grab touch-none select-none active:cursor-grabbing"
                @pointerdown="onDown"
                @pointermove="onMove"
                @pointerup="onUp"
                @pointercancel="onUp"
                @wheel.prevent="onWheel"
                @keydown="onKey"
            />
            <!-- In der App erscheint das Bild rund -->
            <div class="pointer-events-none absolute inset-0 rounded-full shadow-[0_0_0_100vmax_rgb(0_0_0/0.35)] ring-2 ring-white" aria-hidden="true" />
        </div>
        <label v-if="bitmap && maxZoom > 1" class="mt-4 flex min-h-11 items-center gap-3">
            <ZoomOut class="size-5 shrink-0 text-muted" aria-hidden="true" />
            <input type="range" min="1" :max="maxZoom" step="0.01" :value="zoom" class="w-full accent-accent" aria-label="Vergrößern" @input="zoomTo(Number(($event.target as HTMLInputElement).value))" />
            <ZoomIn class="size-5 shrink-0 text-muted" aria-hidden="true" />
        </label>
        <p v-if="failed || error" class="mt-3 text-sm text-danger" role="alert">{{ failed || error }}</p>
        <div class="mt-5 flex flex-wrap justify-end gap-3">
            <button type="button" class="btn btn-quiet" @click="emit('close')">Abbrechen</button>
            <button type="button" class="btn btn-primary" :disabled="!bitmap || busy" @click="apply">Übernehmen</button>
        </div>
    </Modal>
</template>
