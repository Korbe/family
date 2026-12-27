<script setup lang="ts">
import { HttpError } from '@/lib/http';
import { usePush } from '@/lib/push';
import { ref } from 'vue';

const { state, enable, disable } = usePush();
const busy = ref(false);
const error = ref('');

async function run(action: () => Promise<void>) {
    busy.value = true;
    error.value = '';
    try {
        await action();
    } catch (exception) {
        // Der Name des Browserfehlers verrät, ob es am Schlüssel, am Netz oder am Gerät liegt.
        error.value = exception instanceof HttpError ? exception.message : `Dein Browser konnte das nicht einschalten (${exception instanceof Error ? exception.name : 'unbekannter Fehler'}).`;
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <div>
        <button v-if="state === 'off'" type="button" class="btn btn-primary" :disabled="busy" @click="run(enable)">Auf diesem Gerät einschalten</button>
        <div v-else-if="state === 'on'" class="flex flex-wrap items-center gap-3">
            <p class="text-muted">Auf diesem Gerät eingeschaltet.</p>
            <button type="button" class="btn btn-quiet" :disabled="busy" @click="run(disable)">Ausschalten</button>
        </div>
        <p v-else-if="state === 'denied'" class="text-muted">Benachrichtigungen sind im Browser für diese Seite gesperrt. Du kannst sie in den Seiteneinstellungen deines Browsers wieder erlauben.</p>
        <p v-else-if="state === 'needs-install'" class="text-muted">Am iPhone und iPad gibt es Benachrichtigungen, sobald die App am Home-Bildschirm liegt.</p>
        <p v-else-if="state === 'unsupported'" class="text-muted">Dieser Browser kann hier keine Benachrichtigungen empfangen. Sie brauchen eine sichere Verbindung (HTTPS).</p>
        <p v-if="error" class="mt-2 text-sm text-danger" role="alert">{{ error }}</p>
    </div>
</template>
