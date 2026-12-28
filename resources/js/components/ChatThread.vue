<script setup lang="ts">
import { dayKey, relativeDay } from '@/lib/dates';
import { useThread } from '@/lib/thread';
import type { Message, Photo, Timeline, TimelineItem } from '@/types';
import { ArrowDown, Bot, UserPlus } from '@lucide/vue';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import Composer from './Composer.vue';
import Lightbox from './Lightbox.vue';
import MessageBubble from './MessageBubble.vue';

const props = withDefaults(
    defineProps<{ base: string; timeline: Timeline; meId: number; feed?: boolean; canSend?: boolean; placeholder: string; draft?: string | null }>(),
    // Vue macht aus fehlenden Boolean-Props sonst false.
    { canSend: true },
);

const thread = useThread(props.base, props.timeline, props.feed);
const { items, hasMore, loadingOlder, offline } = thread;

const scroller = ref<HTMLElement>();
const content = ref<HTMLElement>();
const atBottom = ref(true);
const missed = ref(false);
const actionError = ref('');
const selected = ref<number | null>(null);
const deleting = ref(false);
const editing = ref<Message | null>(null);
const lightbox = ref<{ photos: Photo[]; index: number; once?: Message } | null>(null);
let revealing = false;

interface Row {
    key: string;
    item: TimelineItem;
    day: string | null;
    first: boolean;
    last: boolean;
}

// Nachrichten derselben Person innerhalb von fünf Minuten bilden eine Gruppe.
const joins = (a: TimelineItem | undefined, b: TimelineItem | undefined) =>
    a?.kind === 'message' &&
    b?.kind === 'message' &&
    a.author.id === b.author.id &&
    Math.abs(Date.parse(a.created_at) - Date.parse(b.created_at)) < 300000 &&
    dayKey(new Date(a.created_at)) === dayKey(new Date(b.created_at));

const rows = computed<Row[]>(() =>
    items.value.map((item, index) => {
        const previous = items.value[index - 1];
        const day = dayKey(new Date(item.created_at));
        return {
            key: `${item.kind}-${item.id}`,
            item,
            day: !previous || dayKey(new Date(previous.created_at)) !== day ? relativeDay(day) : null,
            first: !joins(previous, item),
            last: !joins(item, items.value[index + 1]),
        };
    }),
);

function toBottom(smooth = false) {
    const element = scroller.value;
    element?.scrollTo({ top: element.scrollHeight, behavior: smooth ? 'smooth' : 'auto' });
}

function onScroll() {
    const element = scroller.value!;
    atBottom.value = element.scrollHeight - element.scrollTop - element.clientHeight < 80;
    if (atBottom.value) {
        missed.value = false;
        thread.markRead();
    }
    if (element.scrollTop < 300) older();
}

async function older() {
    const element = scroller.value!;
    if (loadingOlder.value || !hasMore.value) return;
    const distance = element.scrollHeight - element.scrollTop;
    await thread.loadOlder().catch(() => undefined);
    await nextTick();
    // Die Leseposition bleibt stehen, obwohl oben Inhalt dazukommt.
    element.scrollTop = element.scrollHeight - distance;
}

watch(
    () => items.value.at(-1),
    async (item, before) => {
        if (!item || (before && item.kind === before.kind && item.id === before.id)) return;
        // Die letzte Nachricht wurde gelöscht, es kam nichts Neues dazu.
        if (before && !items.value.some((entry) => entry.kind === before.kind && entry.id === before.id)) return;
        const own = item.kind === 'message' && item.author.id === props.meId;
        await nextTick();
        if (atBottom.value || own) {
            toBottom();
            thread.markRead();
        } else {
            missed.value = true;
        }
    },
);

async function like(message: Message) {
    actionError.value = '';
    await thread.toggleLike(message).catch((error) => (actionError.value = error.message));
}

async function reveal(message: Message) {
    if (revealing) return;
    revealing = true;
    actionError.value = '';
    try {
        lightbox.value = { photos: await thread.reveal(message), index: 0, once: message };
    } catch (error) {
        actionError.value = (error as Error).message;
    } finally {
        revealing = false;
    }
}
function closeLightbox() {
    const message = lightbox.value?.once;
    lightbox.value = null;
    if (message) thread.hide(message);
}

function startEdit(message: Message) {
    selected.value = null;
    editing.value = message;
}
async function saveEdit(body: string) {
    await thread.edit(editing.value!, body);
    editing.value = null;
}

async function remove(message: Message) {
    actionError.value = '';
    deleting.value = true;
    try {
        await thread.remove(message);
        selected.value = null;
        if (editing.value?.id === message.id) editing.value = null;
        scroller.value?.focus({ preventScroll: true });
    } catch (error) {
        actionError.value = (error as Error).message;
    } finally {
        deleting.value = false;
    }
}

// Bleibt unten, wenn die Tastatur aufgeht, das Eingabefeld wächst oder Inhalt dazukommt.
let observer: ResizeObserver | undefined;
const onVisible = () => {
    if (atBottom.value) thread.markRead();
};
onMounted(() => {
    toBottom();
    thread.markRead();
    observer = new ResizeObserver(() => atBottom.value && toBottom());
    observer.observe(scroller.value!);
    observer.observe(content.value!);
    document.addEventListener('visibilitychange', onVisible);
});
onBeforeUnmount(() => {
    observer?.disconnect();
    document.removeEventListener('visibilitychange', onVisible);
});
</script>

<template>
    <div class="flex h-full flex-col">
        <slot name="top" />
        <div class="relative min-h-0 flex-1">
            <div ref="scroller" class="h-full overflow-y-auto overscroll-contain px-2 pt-2 pb-4 sm:px-4" tabindex="0" role="log" aria-label="Nachrichten" @scroll.passive="onScroll">
                <div ref="content" class="mx-auto flex min-h-full max-w-3xl flex-col justify-end">
                    <p v-if="loadingOlder" class="py-3 text-center text-sm text-muted">Ältere Nachrichten werden geladen …</p>
                    <slot v-if="!rows.length" name="empty" />
                    <template v-for="row in rows" :key="row.key">
                        <h2 v-if="row.day" class="mx-auto mt-5 mb-1 font-sans text-xs font-semibold tracking-normal text-muted">{{ row.day }}</h2>
                        <MessageBubble
                            v-if="row.item.kind === 'message'"
                            :message="row.item"
                            :own="row.item.author.id === meId"
                            :first="row.first"
                            :last="row.last"
                            :likeable="feed"
                            :deletable="row.item.author.id === meId"
                            :editable="canSend"
                            :selected="selected === row.item.id"
                            :deleting="deleting"
                            @select="selected = $event ? row.item.id : null"
                            @edit="startEdit(row.item as Message)"
                            @remove="remove(row.item as Message)"
                            @like="like(row.item as Message)"
                            @reveal="reveal(row.item as Message)"
                            @photo="lightbox = { photos: (row.item as Message).photos, index: $event }"
                        />
                        <p v-else-if="row.item.shared" class="mx-auto my-3 flex max-w-md items-center gap-2 rounded-full bg-surface px-4 py-1.5 text-center text-sm text-muted">
                            <UserPlus class="size-4 shrink-0 text-accent" aria-hidden="true" /> {{ row.item.body }}
                        </p>
                        <aside v-else class="mx-auto my-4 flex max-w-md items-start gap-3 rounded-2xl border border-dashed border-muted/60 bg-surface px-4 py-3">
                            <Bot class="mt-0.5 size-5 shrink-0 text-accent" aria-hidden="true" />
                            <p class="font-semibold">{{ row.item.body }}</p>
                        </aside>
                    </template>
                </div>
            </div>
            <button v-if="missed" type="button" class="btn btn-primary absolute bottom-3 left-1/2 -translate-x-1/2 shadow-lg" @click="toBottom(true)">
                <ArrowDown class="size-4" aria-hidden="true" /> Neue Nachrichten
            </button>
        </div>
        <p v-if="offline || actionError" class="bg-ink px-4 py-1.5 text-center text-sm text-white" role="status">
            {{ actionError || 'Keine Verbindung. Neue Nachrichten erscheinen, sobald du wieder online bist.' }}
        </p>
        <Composer v-if="canSend" :send="thread.send" :placeholder="placeholder" :draft="draft" :editing="editing" :save="saveEdit" @cancel="editing = null" />
        <p v-else class="border-t border-line bg-surface px-4 py-4 text-center text-sm text-muted">Diese Person ist nicht mehr in der Familie. Du kannst den Verlauf weiter lesen.</p>

        <Lightbox v-if="lightbox" v-model="lightbox.index" :photos="lightbox.photos" :once="!!lightbox.once" @close="closeLightbox" />
    </div>
</template>
