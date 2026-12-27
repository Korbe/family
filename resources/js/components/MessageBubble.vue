<script setup lang="ts">
import { formatTime } from '@/lib/dates';
import type { Message } from '@/types';
import { Heart, Trash2 } from '@lucide/vue';
import { computed, onBeforeUnmount } from 'vue';
import Avatar from './Avatar.vue';

const props = defineProps<{ message: Message; own: boolean; first: boolean; last: boolean; likeable: boolean; deletable: boolean; selected: boolean; deleting: boolean }>();
const emit = defineEmits<{ like: []; photo: [index: number]; select: [on: boolean]; remove: [] }>();

const single = computed(() => (props.message.photos.length === 1 ? props.message.photos[0] : null));

// Antippen oder langes Drücken wählt die eigene Nachricht aus. Über Fotos geht nur langes Drücken, Antippen vergrößert sie.
let timer: ReturnType<typeof setTimeout>;
let held = false;
let origin = { x: 0, y: 0 };
function press(event: PointerEvent) {
    held = false;
    if (!props.deletable || event.button !== 0) return;
    origin = { x: event.clientX, y: event.clientY };
    timer = setTimeout(() => {
        if (!getSelection()?.isCollapsed) return;
        held = true;
        emit('select', true);
    }, 450);
}
function move(event: PointerEvent) {
    if (Math.hypot(event.clientX - origin.x, event.clientY - origin.y) > 10) release();
}
function release() {
    clearTimeout(timer);
}
function click(event: MouseEvent) {
    if (!props.deletable) return;
    if (held) {
        held = false;
        event.preventDefault();
        event.stopPropagation();
        return;
    }
    // Wer am Computer Text markiert, will ihn kopieren.
    if ((event.target as HTMLElement).closest('button') || !getSelection()?.isCollapsed) return;
    emit('select', !props.selected);
}
/** Am Handy käme sonst zusätzlich das Menü des Browsers. */
function menu(event: MouseEvent) {
    if (props.deletable && matchMedia('(pointer: coarse)').matches) event.preventDefault();
}
onBeforeUnmount(release);
</script>

<template>
    <article class="flex items-end gap-2" :class="[own ? 'flex-row-reverse' : '', first ? 'mt-3' : 'mt-0.5']" :aria-label="`${message.author.first_name}, ${formatTime(message.created_at)}`">
        <Avatar v-if="last" :person="message.author" :size="28" />
        <span v-else class="w-7 shrink-0" />

        <div
            class="max-w-[min(78%,34rem)] min-w-0 overflow-hidden rounded-[1.25rem]"
            :class="[
                last ? (own ? 'rounded-br-md' : 'rounded-bl-md') : '',
                deletable ? 'cursor-pointer [-webkit-touch-callout:none] pointer-coarse:select-none' : '',
                selected ? 'ring-2 ring-ink ring-offset-2 ring-offset-canvas' : '',
            ]"
            :style="{ background: message.author.palette.bubble, color: message.author.palette.text }"
            @pointerdown="press"
            @pointermove="move"
            @pointerup="release"
            @pointercancel="release"
            @pointerleave="release"
            @click.capture="click"
            @contextmenu="menu"
        >
            <p v-if="!own && first" class="px-3.5 pt-2 text-xs font-semibold">{{ message.author.first_name }}</p>

            <!-- Feste Breite, damit beim Laden der Fotos nichts springt -->
            <div v-if="message.photos.length" class="grid w-[min(20rem,64vw)] gap-0.5 p-1" :class="{ 'grid-cols-2': !single }">
                <button
                    v-for="(photo, index) in message.photos"
                    :key="photo.id"
                    type="button"
                    class="block overflow-hidden rounded-2xl"
                    :aria-label="`${photo.gif ? 'GIF' : 'Foto'} ${index + 1} vergrößern`"
                    @click="emit('photo', index)"
                >
                    <img
                        :src="photo.thumb"
                        :alt="photo.gif ? 'GIF' : 'Foto'"
                        :width="photo.width"
                        :height="photo.height"
                        loading="lazy"
                        class="object-cover"
                        :class="single ? 'h-auto max-h-96 w-full' : 'aspect-square w-full'"
                    />
                </button>
            </div>

            <div class="flex flex-wrap items-end justify-end gap-x-3 px-3.5 pb-1.5" :class="!own && first ? 'pt-0.5' : 'pt-2'">
                <p v-if="message.body" class="mr-auto min-w-0 leading-snug break-words whitespace-pre-wrap">{{ message.body }}</p>
                <time :datetime="message.created_at" class="text-[0.6875rem] leading-4 tabular-nums">{{ formatTime(message.created_at) }}</time>
            </div>
        </div>

        <button
            v-if="likeable"
            type="button"
            class="flex h-9 min-w-9 shrink-0 items-center justify-center gap-1 rounded-full px-2 text-sm font-semibold text-muted hover:bg-surface"
            :aria-pressed="message.liked"
            :aria-label="`${message.liked ? 'Gefällt mir zurücknehmen' : 'Gefällt mir'}, ${message.likes} bisher`"
            @click="emit('like')"
        >
            <Heart class="size-4.5" :class="message.liked ? 'fill-[#d6336c] text-[#d6336c]' : ''" aria-hidden="true" />
            <span v-if="message.likes" class="tabular-nums">{{ message.likes }}</span>
        </button>
        <button v-if="deletable && !selected" type="button" class="sr-only shrink-0 rounded-full px-3 text-sm font-semibold focus:not-sr-only" @click="emit('select', true)">Nachricht auswählen</button>
    </article>
    <div v-if="selected" class="mt-2 mb-1 flex justify-end gap-2 pr-9">
        <button type="button" class="btn btn-quiet text-sm" :disabled="deleting" @click="emit('select', false)">Abbrechen</button>
        <button type="button" class="btn btn-danger bg-surface text-sm" :disabled="deleting" @click="emit('remove')"><Trash2 class="size-4" aria-hidden="true" /> Für alle löschen</button>
    </div>
</template>
