import type { Message, Once, Photo, Timeline, TimelineItem, Unread } from '@/types';
import { computed, onBeforeUnmount, onMounted, ref, shallowRef } from 'vue';
import { http } from './http';
import { shrinkPhoto } from './image';
import { unread } from './unread';

const POLL_MS = 4000;
const MAX_BACKOFF_MS = 60000;
/** So viele Nachrichten meldet der Server bei jeder Abfrage, siehe RECENT in FeedController und ChatController. */
const RECENT = 50;

interface Updates {
    items: TimelineItem[];
    unread: Unread;
    recent: Recent[];
}

/** Kurzform einer vorhandenen Nachricht. Text nur, wenn er geändert wurde, Likes nur im Feed. */
interface Recent {
    id: number;
    body?: string | null;
    edited_at?: string;
    likes?: number;
    liked?: boolean;
    once?: Once;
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

    function applyChanges(entries: Recent[]): void {
        const byId = new Map(entries.map((entry) => [entry.id, entry]));
        let changed = false;
        const next = items.value.map((item) => {
            const entry = item.kind === 'message' ? byId.get(item.id) : undefined;
            if (!entry || item.kind !== 'message') return item;
            const next = { ...item };
            if (entry.likes !== undefined) {
                next.likes = entry.likes;
                next.liked = entry.liked;
            }
            // Eine Abfrage, die beim Ändern schon unterwegs war, bringt noch den alten Text.
            if (entry.edited_at && (!item.edited_at || Date.parse(entry.edited_at) >= Date.parse(item.edited_at))) {
                next.body = entry.body ?? null;
                next.edited_at = entry.edited_at;
            }
            // Gerade erst geöffnet, die Abfrage wusste noch nichts davon.
            if (entry.once && !(item.once?.state === 'seen' && entry.once.state === 'new') && JSON.stringify(entry.once) !== JSON.stringify(item.once)) {
                next.once = entry.once;
            }
            if (next.once === item.once && next.likes === item.likes && next.liked === item.liked && next.body === item.body && next.edited_at === item.edited_at) return item;
            changed = true;
            return next;
        });
        if (changed) items.value = next;
    }

    /** Entfernt, was andere gelöscht haben. `asked` ist die neueste Nachricht zum Zeitpunkt der Abfrage. */
    function dropDeleted(present: Recent[], asked: number): void {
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
            dropDeleted(updates.recent, asked);
            applyChanges(updates.recent);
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

    async function send(body: string, photos: File[], once: boolean): Promise<void> {
        const data = new FormData();
        if (body) data.append('body', body);
        for (const photo of photos) data.append('photos[]', await shrinkPhoto(photo));
        if (once) data.append('view_once', '1');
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
        applyChanges([{ id: message.id, ...state }]);
    }

    function setOnce(id: number, change: Partial<Once>): void {
        items.value = items.value.map((item) => (item.kind === 'message' && item.id === id && item.once ? { ...item, once: { ...item.once, ...change } } : item));
    }

    /** Geht nur ein einziges Mal, danach verweigert der Server die Dateien. */
    async function reveal(message: Message): Promise<Photo[]> {
        const { photos } = await http<{ photos: Photo[] }>('POST', `${base}/${message.id}/ansehen`);
        setOnce(message.id, { state: 'seen' });
        return photos;
    }

    async function hide(message: Message): Promise<void> {
        // Klappt das nicht, räumt der Server nach einer Viertelstunde selbst auf.
        await http('POST', `${base}/${message.id}/angesehen`).catch(() => undefined);
    }

    async function edit(message: Message, body: string): Promise<void> {
        const saved = await http<Message>('PUT', `${base}/${message.id}`, { body });
        if (!disposed) items.value = items.value.map((item) => (item.kind === 'message' && item.id === saved.id ? saved : item));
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

    return { items, hasMore, loadingOlder, offline, loadOlder, send, markRead, toggleLike, reveal, hide, edit, remove };
}
