import type { Unread } from '@/types';
import { reactive } from 'vue';

/** Zähler der aktiven Familie. Gespeist aus Seitendaten und aus der Abfrage offener Chats. */
export const unread = reactive<Unread>({ feed: 0, chats: 0 });
