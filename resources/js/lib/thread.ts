import type { Message, Timeline, TimelineItem, Unread } from '@/types';
import { computed, onBeforeUnmount, onMounted, ref, shallowRef } from 'vue';
import { http } from './http';
import { shrinkPhoto } from './image';
import { unread } from './unread';

const POLL_MS = 4000;
const MAX_BACKOFF_MS = 60000;
/** So viele Nachrichten meldet der Server bei jeder Abfrage, siehe FeedController::RECENT. */
const RECENT = 50;

interface Updates {
    items: TimelineItem[];
    unread: Unread;
    likes?: { id: number; likes: number; liked: boolean }[];
}

const keyOf = (item: TimelineItem) => `${item.kind}-${item.id}`;

/** Gemeinsame Logik für Familien-Feed und private Chats. `base` ist die Adresse des Verlaufs. */
export function useThread(base: string, initial: Timeline, isFeed: boolean) {
    const items = shallowRef<TimelineItem[]>(initial.items);
    const hasMore = ref(initial.has_more);
    const loadingOlder = ref(false);
    const offline = ref(false);
    const messages = computed(() => items.value.filter((item): item is Message => item.kind === 'message'));
    const lastId = (kind: TimelineItem['kind']) =>
        items.value.reduce((max, item) => (item.kind === kind ? Math.max(max, item.id) : max), 0);

    let timer: ReturnType<typeof setTimeout> | undefined;
    let delay = POLL_MS;
    let polling = false;
    let disposed = false;
    let readUpTo = 0;
    // Eine Abfrage, die beim Löschen schon unterwegs war, soll die Nachricht nicht zurückbringen.
    const removed = new Set<number>();

    function merge(incoming: TimelineItem[]): void {
        const known = new Set(items.value.map(keyOf));
        const fresh = incoming.filter((item) => !known.has(keyOf(item)) && !(item.kind === 'message' && removed.has(item.id)));
        if (fresh.length === 0) return;
        items.value = [...items.value, ...fresh].sort(
            (a, b) => Date.parse(a.created_at) - Date.parse(b.created_at) || a.id - b.id,
        );
    }

    function applyLikes(likes: NonNullable<Updates['likes']>): void {
        const byId = new Map(likes.map((like) => [like.id, like]));
        let changed = false;
        const next = items.value.map((item) => {
            const like = item.kind === 'message' ? byId.get(item.id) : undefined;
            if (!like || item.kind !== 'message' || (item.likes === like.likes && item.liked === like.liked)) return item;
            changed = true;
            return { ...item, likes: like.likes, liked: like.liked };
        });
        if (changed) items.value = next;
    }

    /** Entfernt, was andere gelöscht haben. `asked` ist die neueste Nachricht zum Zeitpunkt der Abfrage. */
    function dropDeleted(present: NonNullable<Updates['likes']>, asked: number): void {
        const ids = new Set(present.map((entry) => entry.id));
        const oldest = present.length < RECENT ? 0 : Math.min(...ids);
        const next = items.value.filter((item) => item.kind !== 'message' || item.id < oldest || item.id > asked || ids.has(item.id));
        if (next.length !== items.value.length) items.value = next;
    }

    async function poll(): Promise<void> {
        clearTimeout(timer);
        if (disposed || polling || document.hidden) return;
        polling = true;
        try {
            const asked = lastId('message');
            const query = `after=${asked}` + (isFeed ? `&after_notice=${lastId('notice')}` : '');
            const updates = await http<Updates>('GET', `${base}/neu?${query}`);
            // Nach einem Familienwechsel darf eine späte Antwort nichts mehr verändern.
            if (disposed) return;
            merge(updates.items);
            if (updates.likes) {
                dropDeleted(updates.likes, asked);
                applyLikes(updates.likes);
            }
            Object.assign(unread, updates.unread);
            offline.value = false;
            delay = POLL_MS;
        } catch {
            offline.value = true;
            delay = Math.min(delay * 2, MAX_BACKOFF_MS);
        } finally {
            polling = false;
            if (!disposed) timer = setTimeout(poll, delay);
        }
    }

    async function loadOlder(): Promise<void> {
        const first = messages.value[0];
        if (!first || loadingOlder.value || !hasMore.value) return;
        loadingOlder.value = true;
        try {
            const page = await http<Timeline>('GET', `${base}/aeltere?before=${first.id}`);
            if (disposed) return;
            merge(page.items);
            hasMore.value = page.has_more;
        } finally {
            loadingOlder.value = false;
        }
    }

    async function send(body: string, photos: File[]): Promise<void> {
        const data = new FormData();
        if (body) data.append('body', body);
        for (const photo of photos) data.append('photos[]', await shrinkPhoto(photo));
        const message = await http<Message>('POST', base, data);
        if (!disposed) merge([message]);
    }

    function markRead(): void {
        const id = lastId('message');
        if (id <= readUpTo || document.hidden) return;
        readUpTo = id;
        if (isFeed) unread.feed = 0;
        http('POST', `${base}/gelesen`, { id }).catch(() => (readUpTo = 0));
    }

    async function toggleLike(message: Message): Promise<void> {
        const state = await http<{ likes: number; liked: boolean }>(message.liked ? 'DELETE' : 'PUT', `${base}/${message.id}/like`);
        applyLikes([{ id: message.id, ...state }]);
    }

    async function remove(message: Message): Promise<void> {
        await http('DELETE', `${base}/${message.id}`);
        removed.add(message.id);
        items.value = items.value.filter((item) => item.kind !== 'message' || item.id !== message.id);
    }

    const wake = () => {
        if (!document.hidden) {
            delay = POLL_MS;
            poll();
        }
    };

    onMounted(() => {
        timer = setTimeout(poll, POLL_MS);
        document.addEventListener('visibilitychange', wake);
        window.addEventListener('online', wake);
        navigator.serviceWorker?.addEventListener('message', wake);
    });

    onBeforeUnmount(() => {
        disposed = true;
        clearTimeout(timer);
        document.removeEventListener('visibilitychange', wake);
        window.removeEventListener('online', wake);
        navigator.serviceWorker?.removeEventListener('message', wake);
    });

    return { items, hasMore, loadingOlder, offline, loadOlder, send, markRead, toggleLike, remove };
}
