<script setup lang="ts">
import Avatar from '@/components/Avatar.vue';
import type { Person } from '@/types';

defineProps<{ members: Person[]; error?: string }>();
const excluded = defineModel<number[]>({ required: true });

function toggle(id: number) {
    excluded.value = excluded.value.includes(id) ? excluded.value.filter((other) => other !== id) : [...excluded.value, id];
}
</script>

<template>
    <fieldset>
        <legend class="font-semibold">Wer macht mit?</legend>
        <p class="mt-1 text-sm text-muted">Nimm das Häkchen weg, wenn jemand nicht mitwichtelt, zum Beispiel weil er oder sie noch zu klein ist.</p>
        <ul class="mt-2">
            <li v-for="person in members" :key="person.id">
                <label class="flex min-h-12 items-center gap-3">
                    <input type="checkbox" class="size-5 shrink-0 accent-accent" :checked="!excluded.includes(person.id)" @change="toggle(person.id)" />
                    <Avatar :person="person" :size="32" />
                    <span class="min-w-0 truncate font-medium" :class="{ 'text-muted': excluded.includes(person.id) }">{{ person.name }}</span>
                </label>
            </li>
        </ul>
        <p v-if="error" class="mt-1 text-sm text-danger" role="alert">{{ error }}</p>
    </fieldset>
</template>
