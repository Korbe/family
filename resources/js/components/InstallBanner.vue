<script setup lang="ts">
import { useInstall } from '@/lib/install';
import { Share, X } from '@lucide/vue';

defineEmits<{ close: [] }>();

const { promptEvent, install } = useInstall();
</script>

<template>
    <section class="flex items-center gap-3 border-b border-line bg-surface py-2.5 pr-1 pl-4 text-sm" aria-label="App installieren">
        <img src="/icons/icon-192.png" alt="" class="size-11 shrink-0 rounded-xl" />
        <div class="mr-auto min-w-0">
            <p class="font-semibold">App installieren</p>
            <p v-if="promptEvent" class="text-muted">Schneller öffnen</p>
            <p v-else class="text-muted">
                Tippe auf <Share class="inline size-4 align-text-bottom" aria-label="Teilen" /> und dann auf „Zum Home-Bildschirm“.
            </p>
        </div>
        <button v-if="promptEvent" type="button" class="btn btn-primary shrink-0" @click="install">Installieren</button>
        <button type="button" class="flex size-11 shrink-0 items-center justify-center rounded-full hover:bg-canvas" aria-label="Hinweis schließen" @click="$emit('close')"><X class="size-4" aria-hidden="true" /></button>
    </section>
</template>
