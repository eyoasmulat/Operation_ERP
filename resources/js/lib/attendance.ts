export type AttendanceTone = 'green' | 'amber' | 'red' | 'slate' | 'indigo';

export const time = (value: string | null) => (value === null ? '-' : new Date(value).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }));

export const dateTime = (value: string | null) => (value === null ? '-' : new Date(value).toLocaleString());

export const duration = (minutes: number | null) => (minutes === null ? '-' : `${Math.floor(minutes / 60)}h ${String(minutes % 60).padStart(2, '0')}m`);

export const statusTone = (status: string): AttendanceTone =>
    status === 'present' || status === 'remote' ? 'green' : status === 'late' || status === 'half_day' ? 'amber' : status === 'absent' ? 'red' : 'slate';

/** Things that need someone's review are red; informational ones are amber. */
export const exceptionTone = (code: string): AttendanceTone => (code === 'late' || code === 'early_departure' ? 'amber' : code === 'correction_pending' ? 'indigo' : 'red');

export const weekdays: { value: number; label: string }[] = [
    { value: 1, label: 'Mon' },
    { value: 2, label: 'Tue' },
    { value: 3, label: 'Wed' },
    { value: 4, label: 'Thu' },
    { value: 5, label: 'Fri' },
    { value: 6, label: 'Sat' },
    { value: 7, label: 'Sun' },
];
