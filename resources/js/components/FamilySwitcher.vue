<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { Check, ChevronDown, Plus } from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

const page = usePage();
const family = computed(() => page.props.family);
const open = ref(false);
const root = ref<HTMLElement>();
const trigger = ref<HTMLButtonElement>();

function close(focus = false) {
    if (!open.value) return;
    open.value = false;
    if (focus) trigger.value?.focus();
}
const onPointer = (event: PointerEvent) => {
    if (!root.value?.contains(event.target as Node)) close();
};
onMounted(() => document.addEventListener('pointerdown', onPointer));
onBeforeUnmount(() => document.removeEventListener('pointerdown', onPointer));
</script>

<template>
    <div ref="root" class="relative" @keydown.esc="close(true)">
        <button
            ref="trigger"
            type="button"
            class="flex min-h-11 max-w-full items-center gap-1.5 rounded-xl px-2.5 hover:bg-canvas"
            :aria-expanded="open"
            aria-haspopup="true"
            :aria-label="family ? `Family Sync, ${family.name}, Familie wechseln` : 'Familie wechseln'"
            @click="open = !open"
        >
            <span class="min-w-0 text-left">
                <span v-if="family" class="block text-xs leading-4 font-semibold text-muted">Family Sync</span>
                <span class="block truncate font-display text-xl leading-6 font-bold tracking-tight">{{ family?.name ?? 'Family Sync' }}</span>
            </span>
            <ChevronDown class="size-5 shrink-0 transition-transform" :class="{ 'rotate-180': open }" aria-hidden="true" />
        </button>

        <div v-if="open" class="absolute top-full left-0 z-30 mt-2 w-72 max-w-[78vw] rounded-2xl border border-line bg-surface p-1.5 shadow-xl">
            <ul class="max-h-[60dvh] overflow-y-auto">
                <li v-for="entry in page.props.families" :key="entry.id">
                    <Link
                        :href="`/familie/${entry.id}/feed`"
                        class="flex min-h-11 items-center justify-between gap-3 rounded-xl px-3 font-medium hover:bg-canvas"
                        :aria-current="entry.id === family?.id ? 'true' : undefined"
                        @click="close()"
                    >
                        <span class="truncate">{{ entry.name }}</span>
                        <Check v-if="entry.id === family?.id" class="size-5 shrink-0 text-accent" aria-hidden="true" />
                    </Link>
                </li>
            </ul>
            <Link
                v-if="page.props.auth?.can_create_families"
                href="/familien/neu"
                class="mt-1 flex min-h-11 items-center gap-2 rounded-xl border-t border-line px-3 text-muted hover:bg-canvas"
                @click="close()"
            >
                <Plus class="size-5" aria-hidden="true" /> Neue Familie gründen
            </Link>
        </div>
    </div>
</template>
