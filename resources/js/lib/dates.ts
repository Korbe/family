import type { CalendarEvent } from '@/types';

const format = (options: Intl.DateTimeFormatOptions) => new Intl.DateTimeFormat('de-AT', options);

const time = format({ hour: '2-digit', minute: '2-digit' });
const dayShort = format({ weekday: 'short', day: 'numeric', month: 'short' });
const dayLong = format({ weekday: 'long', day: 'numeric', month: 'long' });
const dayYear = format({ day: 'numeric', month: 'long', year: 'numeric' });
const monthName = format({ month: 'long', year: 'numeric' });

export const pad = (value: number) => String(value).padStart(2, '0');

/** Kalendertag in der Zeitzone des Geräts als JJJJ-MM-TT */
export const dayKey = (date: Date) => `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;

/** "2027-01-03" als lokaler Tag, nicht als Mitternacht UTC */
export function fromDayKey(key: string): Date {
    const [year, month, day] = key.split('-').map(Number);
    return new Date(year, month - 1, day);
}

export const addDays = (date: Date, days: number) => new Date(date.getFullYear(), date.getMonth(), date.getDate() + days);

export const formatTime = (iso: string) => time.format(new Date(iso));
export const formatDay = (key: string) => dayLong.format(fromDayKey(key));
export const formatDate = (key: string) => dayYear.format(fromDayKey(key));
export const formatMonth = (month: string) => monthName.format(fromDayKey(`${month}-01`));

export function relativeDay(key: string): string {
    const today = new Date();
    if (key === dayKey(today)) return 'Heute';
    if (key === dayKey(addDays(today, 1))) return 'Morgen';
    if (key === dayKey(addDays(today, -1))) return 'Gestern';
    const date = fromDayKey(key);
    return date.getFullYear() === today.getFullYear() ? dayLong.format(date) : dayYear.format(date);
}

export function shortStamp(iso: string): string {
    const date = new Date(iso);
    return dayKey(date) === dayKey(new Date()) ? time.format(date) : format({ day: 'numeric', month: 'numeric' }).format(date);
}

export const eventStart = (event: CalendarEvent) => (event.all_day ? event.starts_at : dayKey(new Date(event.starts_at)));
export const eventEnd = (event: CalendarEvent) => (event.all_day ? event.ends_at : dayKey(new Date(event.ends_at)));

export function eventTime(event: CalendarEvent): string {
    const start = eventStart(event);
    const end = eventEnd(event);
    if (event.all_day) {
        return start === end ? 'Ganztägig' : `bis ${dayShort.format(fromDayKey(end))}`;
    }
    return start === end
        ? `${formatTime(event.starts_at)} bis ${formatTime(event.ends_at)}`
        : `${formatTime(event.starts_at)} bis ${dayShort.format(fromDayKey(end))}, ${formatTime(event.ends_at)}`;
}
