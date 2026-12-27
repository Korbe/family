<script setup lang="ts">
import { COLOR_SHAPES } from '@/lib/shapes';
</script>

<template>
    <div class="min-h-dvh lg:grid lg:grid-cols-[1fr_1.1fr]">
        <!-- Viele Farben, ein Gespräch: die Grundidee der App als Bild -->
        <div class="relative h-28 overflow-hidden bg-surface lg:h-auto" aria-hidden="true">
            <span
                v-for="(shape, index) in COLOR_SHAPES"
                :key="index"
                class="absolute h-3 rounded-lg lg:h-20 lg:rounded-[2rem]"
                :class="shape.own ? 'rounded-br-xs lg:rounded-br-lg' : 'rounded-bl-xs lg:rounded-bl-lg'"
                :style="{ background: shape.color, top: shape.top, width: shape.width, [shape.own ? 'right' : 'left']: shape.offset }"
            />
        </div>
        <main class="flex flex-col justify-center px-5 py-8 sm:px-10">
            <div class="mx-auto w-full max-w-md">
                <slot />
            </div>
        </main>
    </div>
</template>
