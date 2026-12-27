<script setup lang="ts">
import type { Photo } from '@/types';
import { ChevronLeft, ChevronRight, X } from '@lucide/vue';
import { computed, onMounted, ref } from 'vue';

const props = defineProps<{ photos: Photo[] }>();
const index = defineModel<number>({ required: true });
const emit = defineEmits<{ close: [] }>();
const dialog = ref<HTMLDialogElement>();
const photo = computed(() => props.photos[index.value]);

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
                <span class="pl-3 text-sm">{{ photos.length > 1 ? `${index + 1} von ${photos.length}` : '' }}</span>
                <button type="button" class="flex size-11 items-center justify-center rounded-full hover:bg-white/15" aria-label="Schließen" @click="dialog?.close()">
                    <X class="size-6" aria-hidden="true" />
                </button>
            </div>
            <div class="relative flex min-h-0 flex-1 items-center justify-center">
                <img v-if="photo" :key="photo.id" :src="photo.url" alt="Foto in voller Größe" class="max-h-full max-w-full object-contain" />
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
