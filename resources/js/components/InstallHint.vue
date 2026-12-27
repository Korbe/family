<script setup lang="ts">
import { useInstall } from '@/lib/install';
import { Download, Share } from '@lucide/vue';

const { promptEvent, installed, install, ios } = useInstall();
</script>

<template>
    <p v-if="installed" class="text-muted">Die App ist auf diesem Gerät installiert.</p>
    <button v-else-if="promptEvent" type="button" class="btn btn-primary" @click="install"><Download class="size-5" aria-hidden="true" /> App installieren</button>
    <p v-else-if="ios" class="text-muted">
        Tippe in Safari auf <Share class="inline size-5 align-text-bottom" aria-label="Teilen" /> und dann auf „Zum Home-Bildschirm“.
    </p>
    <p v-else class="text-muted">Öffne das Menü deines Browsers und wähle „App installieren“ oder „Zum Startbildschirm hinzufügen“.</p>
</template>
