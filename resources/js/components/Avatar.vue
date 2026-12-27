<script setup lang="ts">
import type { Person } from '@/types';

withDefaults(defineProps<{ person: Person; size?: number }>(), { size: 32 });
</script>

<template>
    <img
        v-if="person.avatar"
        :src="person.avatar"
        alt=""
        :width="size"
        :height="size"
        class="shrink-0 rounded-full object-cover"
        :style="{ width: `${size}px`, height: `${size}px` }"
    />
    <span
        v-else
        class="inline-flex shrink-0 items-center justify-center rounded-full font-semibold select-none"
        :style="{
            width: `${size}px`,
            height: `${size}px`,
            fontSize: `${Math.max(11, size * 0.38)}px`,
            background: person.palette.bubble,
            color: person.palette.text,
        }"
        aria-hidden="true"
        >{{ person.initials }}</span
    >
</template>
