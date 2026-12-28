<script setup lang="ts">
import type { Photo } from '@/types';
import { ChevronLeft, ChevronRight, X } from '@lucide/vue';
import { computed, onMounted, ref, watch } from 'vue';

const props = defineProps<{ photos: Photo[]; once?: boolean }>();
const index = defineModel<number>({ required: true });
const emit = defineEmits<{ close: [] }>();
const dialog = ref<HTMLDialogElement>();
const photo = computed(() => props.photos[index.value]);

// Bei „Einmal ansehen“ gibt es kein zweites Öffnen, deshalb lässt sich ein Ladefehler hier beheben.
const failed = ref(false);
const attempt = ref(0);
watch(index, () => (failed.value = false));
function retry() {
    failed.value = false;
    attempt.value++;
}

function step(by: number) {
    const next = index.value + by;
    if (next >= 0 && next < props.photos.length) index.value = next;
}
onMounted(() => dialog.value?.showModal());
</script>

<template>
    <dialog
        ref="dialog"
        class="m-0 h-dvh max-h-none w-screen max-w-none bg-ink text-white"
        aria-label="Foto ansehen"
        @close="emit('close')"
        @keydown.left="step(-1)"
        @keydown.right="step(1)"
    >
        <div class="flex h-full flex-col pt-[env(safe-area-inset-top)] pb-[env(safe-area-inset-bottom)]">
            <div class="flex items-center justify-between p-2">
                <span class="pl-3 text-sm">{{ photos.length > 1 ? `${index + 1} von ${photos.length}` : '' }}<template v-if="once">{{ photos.length > 1 ? ', ' : '' }}nur jetzt zu sehen</template></span>
                <button type="button" class="flex size-11 items-center justify-center rounded-full hover:bg-white/15" aria-label="Schließen" @click="dialog?.close()">
                    <X class="size-6" aria-hidden="true" />
                </button>
            </div>
            <div class="relative flex min-h-0 flex-1 items-center justify-center">
                <div v-if="failed" class="p-6 text-center" role="alert">
                    <p>Das ließ sich nicht {{ photo.video ? 'abspielen' : 'laden' }}.</p>
                    <button type="button" class="btn mt-4 border border-white/60 hover:bg-white/15" @click="retry">Noch einmal versuchen</button>
                </div>
                <video
                    v-else-if="photo?.video"
                    :key="`${photo.id}-${attempt}`"
                    :src="photo.url"
                    controls
                    autoplay
                    playsinline
                    :controlslist="once ? 'nodownload noremoteplayback' : undefined"
                    :disablepictureinpicture="once"
                    class="max-h-full max-w-full"
                    @error="failed = true"
                    @keydown.stop
                    @contextmenu="once && $event.preventDefault()"
                />
                <img
                    v-else-if="photo"
                    :key="`${photo.id}-${attempt}`"
                    :src="photo.url"
                    alt="Foto in voller Größe"
                    :draggable="!once"
                    class="max-h-full max-w-full object-contain"
                    :class="{ 'select-none [-webkit-touch-callout:none]': once }"
                    @error="failed = true"
                    @contextmenu="once && $event.preventDefault()"
                />
                <button v-if="index > 0" type="button" class="absolute left-2 flex size-11 items-center justify-center rounded-full bg-ink/70 hover:bg-ink" aria-label="Vorheriges Foto" @click="step(-1)">
                    <ChevronLeft class="size-6" aria-hidden="true" />
                </button>
                <button v-if="index < photos.length - 1" type="button" class="absolute right-2 flex size-11 items-center justify-center rounded-full bg-ink/70 hover:bg-ink" aria-label="Nächstes Foto" @click="step(1)">
                    <ChevronRight class="size-6" aria-hidden="true" />
                </button>
            </div>
            <slot />
        </div>
    </dialog>
</template>
