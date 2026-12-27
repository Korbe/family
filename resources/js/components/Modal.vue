<script setup lang="ts">
import { X } from '@lucide/vue';
import { onMounted, ref } from 'vue';

defineProps<{ title: string }>();
const emit = defineEmits<{ close: [] }>();
const dialog = ref<HTMLDialogElement>();
onMounted(() => dialog.value?.showModal());
</script>

<template>
    <dialog
        ref="dialog"
        class="m-auto max-h-[92dvh] w-[min(32rem,calc(100vw-1.5rem))] overflow-y-auto rounded-3xl bg-surface p-5 text-ink sm:p-6"
        :aria-label="title"
        @close="emit('close')"
        @click.self="dialog?.close()"
    >
        <div class="mb-4 flex items-center justify-between gap-4">
            <h2 class="text-xl font-bold">{{ title }}</h2>
            <button type="button" class="-mr-2 flex size-11 items-center justify-center rounded-full hover:bg-canvas" aria-label="Schließen" @click="dialog?.close()">
                <X class="size-5" aria-hidden="true" />
            </button>
        </div>
        <slot />
    </dialog>
</template>
