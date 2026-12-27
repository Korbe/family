<script setup lang="ts">
import { useId } from 'vue';

defineOptions({ inheritAttrs: false });
defineProps<{ label: string; error?: string; hint?: string; multiline?: boolean }>();
const model = defineModel<string | null>();
const id = useId();
</script>

<template>
    <div>
        <label :for="id" class="mb-1.5 block text-sm font-semibold">{{ label }}</label>
        <component
            :is="multiline ? 'textarea' : 'input'"
            :id="id"
            v-bind="$attrs"
            :value="model ?? ''"
            class="field"
            :rows="multiline ? 3 : undefined"
            :aria-invalid="error ? 'true' : undefined"
            :aria-describedby="error || hint ? `${id}-info` : undefined"
            @input="model = ($event.target as HTMLInputElement).value"
        />
        <p v-if="error || hint" :id="`${id}-info`" class="mt-1.5 text-sm" :class="error ? 'text-danger' : 'text-muted'">{{ error || hint }}</p>
    </div>
</template>
