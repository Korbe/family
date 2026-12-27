<script setup lang="ts">
import WichtelMembers from '@/components/WichtelMembers.vue';
import type { Person } from '@/types';
import { useForm } from '@inertiajs/vue3';

const props = defineProps<{ url: string; members: Person[]; excluded: number[] }>();
const form = useForm({ excluded: [...props.excluded] });
</script>

<template>
    <form class="card space-y-4" @submit.prevent="form.put(url, { preserveScroll: true, onSuccess: () => form.defaults() })">
        <WichtelMembers v-model="form.excluded" :members="members" :error="form.errors.excluded" />
        <p v-if="form.isDirty" class="text-sm text-muted">Nimmst du jemanden heraus, wird ein schon eingetragener Wunsch gelöscht.</p>
        <button type="submit" class="btn btn-quiet" :disabled="form.processing || !form.isDirty">Auswahl speichern</button>
    </form>
</template>
