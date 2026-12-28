export interface Palette {
    bubble: string;
    text: string;
    accent: string;
}

export interface Person {
    id: number;
    name: string;
    first_name: string;
    initials: string;
    avatar: string | null;
    palette: Palette;
}

export interface Photo {
    id: number;
    url: string;
    thumb: string;
    width: number;
    height: number;
    gif: boolean;
    video: boolean;
}

/** Foto oder Video zum einmal Ansehen. Die Adressen gibt es erst beim Öffnen. */
export interface Once {
    state: 'new' | 'seen' | 'gone' | 'own';
    /** null, sobald die Dateien gelöscht sind */
    label: string | null;
    /** Nur für die Person, die es geschickt hat */
    seen?: number;
    of?: number;
}

export interface Message {
    kind: 'message';
    id: number;
    body: string | null;
    photos: Photo[];
    author: Person;
    created_at: string;
    once: Once | null;
    /** Zeitpunkt der letzten Änderung am Text */
    edited_at: string | null;
    /** Nur im Familien-Feed vorhanden, private Chats kennen keine Likes. */
    likes?: number;
    liked?: boolean;
}

export interface Notice {
    kind: 'notice';
    id: number;
    /** Sehen alle Mitglieder, etwa bei einem Beitritt. */
    shared: boolean;
    body: string;
    created_at: string;
}

export type TimelineItem = Message | Notice;

export interface Timeline {
    items: TimelineItem[];
    has_more: boolean;
}

/** Fortschritt des eigenen Profils. */
export interface Completion {
    percent: number;
    steps: { key: string; label: string; done: boolean }[];
}

export interface Unread {
    feed: number;
    chats: number;
}

export interface CalendarEvent {
    id: number;
    title: string;
    description: string | null;
    location: string | null;
    all_day: boolean;
    starts_at: string;
    ends_at: string;
    creator: string | null;
    can_edit: boolean;
}

export interface BirthdayEntry {
    member_id: number;
    name: string;
    date: string;
    age: number;
}

export interface Album {
    id: number;
    name: string;
    count: number;
    cover: string | null;
    can_edit: boolean;
}

export interface GalleryItem {
    id: number;
    caption: string | null;
    photo: Photo | null;
    author: string;
    created_at: string;
    can_edit: boolean;
}

export interface ConversationSummary {
    id: number;
    other: Person | null;
    preview: { mine: boolean; text: string } | null;
    last_message_at: string;
    unread: number;
}

export interface Report {
    id: number;
    type: 'wish' | 'bug';
    status: 'open' | 'doing' | 'done' | 'declined';
    body: string;
    created_at: string;
}

export type Presets = Record<string, { label: string; color: string }>;

export interface PaletteChoice {
    source: 'preset' | 'favorite' | 'mixer';
    preset: string | null;
    color: string | null;
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            auth: (Person & { email: string; email_confirmed: boolean; can_create_families: boolean; new_reports: number | null }) | null;
            families: { id: string; name: string }[];
            video_mb: number;
            family: { id: string; name: string; is_admin: boolean; can_invite: boolean; colors: string[]; unread: Unread } | null;
            flash: { status: string | null; invite_link: string | null };
            push_key: string | null;
        };
    }
}
