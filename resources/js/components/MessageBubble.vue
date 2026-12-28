<script setup lang="ts">
import { formatTime } from '@/lib/dates';
import type { Message } from '@/types';
import { Eye, EyeOff, Heart, Pencil, Play, Trash2, X } from '@lucide/vue';
import { computed, onBeforeUnmount } from 'vue';
import Avatar from './Avatar.vue';

const props = defineProps<{ message: Message; own: boolean; first: boolean; last: boolean; likeable: boolean; deletable: boolean; editable: boolean; selected: boolean; deleting: boolean }>();
const emit = defineEmits<{ like: []; photo: [index: number]; reveal: []; select: [on: boolean]; remove: []; edit: [] }>();

const single = computed(() => (props.message.photos.length === 1 ? props.message.photos[0] : null));

const onceText = computed(() => {
    const once = props.message.once;
    if (!once) return '';
    if (once.state === 'seen') return 'Angesehen';
    if (once.state === 'gone') return 'Nicht mehr verfügbar';
    if (once.state === 'new') return `${once.label} einmal ansehen`;
    if (!once.seen) return once.label ? 'Noch nicht angesehen' : 'Von niemandem angesehen';
    return once.of === 1 ? 'Angesehen' : `${once.seen} von ${once.of} haben es angesehen`;
});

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

            <div v-if="message.once" class="px-1 pt-1">
                <button v-if="message.once.state === 'new'" type="button" class="flex min-h-12 w-full items-center gap-2.5 rounded-2xl border-2 border-current px-3.5 font-semibold" @click="emit('reveal')">
                    <Eye class="size-5 shrink-0" aria-hidden="true" /> {{ onceText }}
                </button>
                <p v-else class="flex min-h-11 items-center gap-2.5 px-2.5"><component :is="message.once.state === 'own' ? Eye : EyeOff" class="size-5 shrink-0" aria-hidden="true" /> {{ onceText }}</p>
            </div>

            <!-- Feste Breite, damit beim Laden der Fotos nichts springt -->
            <div v-if="message.photos.length" class="grid w-[min(20rem,64vw)] gap-0.5 p-1" :class="{ 'grid-cols-2': !single }">
                <button
                    v-for="(photo, index) in message.photos"
                    :key="photo.id"
                    type="button"
                    class="relative block overflow-hidden rounded-2xl"
                    :aria-label="photo.video ? 'Video abspielen' : `${photo.gif ? 'GIF' : 'Foto'} ${index + 1} vergrößern`"
                    @click="emit('photo', index)"
                >
                    <template v-if="photo.video">
                        <!-- #t zeigt am iPhone das erste Bild statt einer leeren Fläche -->
                        <video :src="`${photo.url}#t=0.1`" :width="photo.width" :height="photo.height" preload="metadata" muted playsinline tabindex="-1" class="pointer-events-none bg-ink object-cover" :class="single ? 'h-auto max-h-96 w-full' : 'aspect-square w-full'" />
                        <span class="absolute inset-0 m-auto flex size-14 items-center justify-center rounded-full bg-ink/70 text-white"><Play class="size-7 translate-x-0.5 fill-current" aria-hidden="true" /></span>
                    </template>
                    <img
                        v-else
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
                <span class="text-[0.6875rem] leading-4 tabular-nums"><template v-if="message.edited_at">bearbeitet </template><time :datetime="message.created_at">{{ formatTime(message.created_at) }}</time></span>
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
    <div v-if="selected" class="mt-2 mb-1 flex justify-end gap-1.5 sm:pr-9">
        <button type="button" class="flex size-11 items-center justify-center rounded-full hover:bg-surface" aria-label="Auswahl aufheben" :disabled="deleting" @click="emit('select', false)"><X class="size-5" aria-hidden="true" /></button>
        <button v-if="editable" type="button" class="btn btn-quiet px-3 text-sm whitespace-nowrap" :disabled="deleting" @click="emit('edit')"><Pencil class="size-4" aria-hidden="true" /> Bearbeiten</button>
        <button type="button" class="btn btn-danger bg-surface px-3 text-sm whitespace-nowrap" :disabled="deleting" @click="emit('remove')"><Trash2 class="size-4" aria-hidden="true" /> Für alle löschen</button>
    </div>
</template>
