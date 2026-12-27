import type { Report } from '@/types';

export const REPORT_STATUS: Record<Report['status'], string> = { open: 'Neu', doing: 'In Arbeit', done: 'Erledigt', declined: 'Nicht geplant' };
export const REPORT_TYPE: Record<Report['type'], string> = { wish: 'Wunsch', bug: 'Fehler' };
