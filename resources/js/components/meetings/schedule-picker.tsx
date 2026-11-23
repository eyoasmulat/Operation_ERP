import { useEffect, useMemo, useState } from 'react';
import { AlertTriangle, Calendar, Clock } from 'lucide-react';
import MiniCalendar from '@/components/common/mini-calendar';
import { cn } from '@/lib/utils';

type BusySlot = {
    meeting_id: number;
    meeting_number: string | null;
    title: string;
    starts_at: string;
    ends_at: string;
    start_time: string;
    end_time: string;
    users: string[];
};

const DURATIONS = [15, 30, 45, 60, 90, 120, 180];

const pad2 = (value: number) => String(value).padStart(2, '0');

/** Half-hour slots from 07:00 to 19:30, plus the current start time when it is off the grid. */
function slotsFor(current: string): string[] {
    const slots = new Set<string>();

    for (let minutes = 7 * 60; minutes <= 19 * 60 + 30; minutes += 30) {
        slots.add(`${pad2(Math.floor(minutes / 60))}:${pad2(minutes % 60)}`);
    }

    if (current !== '') {
        slots.add(current);
    }

    return [...slots].sort();
}

const toMinutes = (time: string) => Number(time.slice(0, 2)) * 60 + Number(time.slice(3, 5));

/** 'YYYY-MM-DDTHH:mm' plus a number of minutes, as the same format (local time, no time zones involved). */
function addMinutes(date: string, time: string, minutes: number): string {
    const result = new Date(`${date}T${time}:00`);
    result.setMinutes(result.getMinutes() + minutes);

    return `${result.getFullYear()}-${pad2(result.getMonth() + 1)}-${pad2(result.getDate())}T${pad2(result.getHours())}:${pad2(result.getMinutes())}`;
}

export type SchedulePickerProps = {
    startsAt: string;
    endsAt: string;
    onChange: (startsAt: string, endsAt: string) => void;
    errors?: { starts_at?: string; ends_at?: string };
    participantUserIds?: number[];
    excludeMeetingId?: number | null;
};

function overlapsRange(startA: string, endA: string, startB: string, endB: string): boolean {
    if (!startA || !endA || !startB || !endB) {
        return false;
    }

    const a0 = new Date(startA).getTime();
    const a1 = new Date(endA).getTime();
    const b0 = new Date(startB).getTime();
    const b1 = new Date(endB).getTime();

    return a0 < b1 && a1 > b0;
}

export default function SchedulePicker({
    startsAt,
    endsAt,
    onChange,
    errors = {},
    participantUserIds = [],
    excludeMeetingId = null,
}: SchedulePickerProps) {
    const date = startsAt.slice(0, 10);
    const time = startsAt.slice(11, 16);
    const length = startsAt && endsAt ? Math.max(15, Math.round((new Date(endsAt).getTime() - new Date(startsAt).getTime()) / 60000)) : 60;
    const lengths = DURATIONS.includes(length) ? DURATIONS : [...DURATIONS, length].sort((a, b) => a - b);

    const [busySlots, setBusySlots] = useState<BusySlot[]>([]);
    const [checking, setChecking] = useState(false);

    const userIdsKey = useMemo(
        () =>
            Array.from(new Set(participantUserIds.filter((id) => Number.isInteger(id) && id > 0)))
                .sort((a, b) => a - b)
                .join(','),
        [participantUserIds],
    );

    useEffect(() => {
        if (!date || !/^\d{4}-\d{2}-\d{2}$/.test(date)) {
            setBusySlots([]);
            return;
        }

        const controller = new AbortController();
        const params = new URLSearchParams({ date });

        if (userIdsKey !== '') {
            userIdsKey.split(',').forEach((id) => params.append('user_ids[]', id));
        }
        if (excludeMeetingId !== null) {
            params.set('exclude_meeting_id', String(excludeMeetingId));
        }

        setChecking(true);

        fetch(`/meetings/availability?${params.toString()}`, {
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            signal: controller.signal,
        })
            .then((response) => (response.ok ? response.json() : { busy_slots: [] }))
            .then((payload: { busy_slots?: BusySlot[] }) => {
                setBusySlots(Array.isArray(payload.busy_slots) ? payload.busy_slots : []);
            })
            .catch(() => {
                if (!controller.signal.aborted) {
                    setBusySlots([]);
                }
            })
            .finally(() => {
                if (!controller.signal.aborted) {
                    setChecking(false);
                }
            });

        return () => controller.abort();
    }, [date, userIdsKey, excludeMeetingId]);

    const activeConflicts = useMemo(
        () => busySlots.filter((slot) => overlapsRange(startsAt, endsAt, slot.starts_at, slot.ends_at)),
        [busySlots, startsAt, endsAt],
    );

    function slotConflicts(slotTime: string): BusySlot[] {
        if (!date) {
            return [];
        }

        const candidateStart = `${date}T${slotTime}`;
        const candidateEnd = addMinutes(date, slotTime, length);

        return busySlots.filter((busy) => overlapsRange(candidateStart, candidateEnd, busy.starts_at, busy.ends_at));
    }

    function update(nextDate: string, nextTime: string, nextLength: number) {
        onChange(`${nextDate}T${nextTime}`, addMinutes(nextDate, nextTime, nextLength));
    }

    return (
        <div className="rounded-2xl border border-blue-200/60 bg-blue-50/30 p-5 space-y-4">
            <div className="flex items-center justify-between gap-2 text-xs font-bold uppercase tracking-wider text-blue-900">
                <div className="flex items-center gap-2">
                    <Calendar className="size-3.5" />
                    <span>Meeting Schedule & Duration</span>
                </div>
                {checking && <span className="text-[11px] font-medium normal-case text-muted-foreground">Checking availability...</span>}
            </div>

            <div className="grid gap-6 md:grid-cols-2">
                <div className="rounded-xl border border-border bg-card p-3 shadow-xs">
                    <MiniCalendar value={date} onChange={(next) => update(next, time || '09:00', length)} />
                </div>

                <div className="space-y-4">
                    <div>
                        <p className="mb-2 text-xs font-bold uppercase tracking-wider text-muted-foreground">
                            {date ? new Date(`${date}T00:00:00`).toLocaleDateString(undefined, { weekday: 'long', day: 'numeric', month: 'short' }) : 'Pick a Date'} · Start Time
                        </p>
                        <div className="grid grid-cols-4 gap-1.5 max-h-48 overflow-y-auto p-0.5">
                            {slotsFor(time).map((slot) => {
                                const conflicts = slotConflicts(slot);
                                const hasConflict = conflicts.length > 0;
                                const isSelected = slot === time;
                                const title = hasConflict
                                    ? `Conflict: ${conflicts.map((c) => `${c.title} (${c.start_time}–${c.end_time}${c.users.length ? ` · ${c.users.join(', ')}` : ''})`).join('; ')}`
                                    : undefined;

                                return (
                                    <button
                                        key={slot}
                                        type="button"
                                        title={title}
                                        aria-pressed={isSelected}
                                        onClick={() => update(date || startsAt.slice(0, 10), slot, length)}
                                        className={cn(
                                            'rounded-lg border px-1 py-1.5 text-center text-xs font-semibold transition-all focus-visible:ring-2 focus-visible:ring-primary focus-visible:outline-none',
                                            isSelected && hasConflict
                                                ? 'border-destructive bg-destructive text-destructive-foreground shadow-xs'
                                                : isSelected
                                                  ? 'border-primary bg-primary text-primary-foreground shadow-xs'
                                                  : hasConflict
                                                    ? 'border-amber-300 bg-amber-50 text-amber-800 hover:bg-amber-100'
                                                    : 'border-border bg-card text-foreground hover:bg-muted',
                                        )}
                                    >
                                        {slot}
                                    </button>
                                );
                            })}
                        </div>
                    </div>

                    <div className="space-y-1.5">
                        <label htmlFor="meeting_length" className="block text-xs font-semibold text-foreground">
                            Meeting Length
                        </label>
                        <select
                            id="meeting_length"
                            className="h-9 w-full rounded-md border border-input bg-background px-3 py-1 text-sm shadow-xs transition-colors focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring"
                            value={length}
                            onChange={(e) => update(date, time || '09:00', Number(e.target.value))}
                        >
                            {lengths.map((minutes) => (
                                <option key={minutes} value={minutes}>
                                    {minutes < 60
                                        ? `${minutes} minutes`
                                        : minutes % 60 === 0
                                          ? `${minutes / 60} hour${minutes === 60 ? '' : 's'}`
                                          : `${Math.floor(minutes / 60)} h ${minutes % 60} min`}
                                </option>
                            ))}
                        </select>
                    </div>

                    {startsAt && endsAt && (
                        <div className="flex items-center gap-2 rounded-xl bg-blue-100/80 px-3.5 py-2.5 text-xs font-bold text-blue-900">
                            <Clock className="size-4 shrink-0 text-blue-700" />
                            <span>
                                {time} to {endsAt.slice(11, 16)} ({length < 60 ? `${length} mins` : `${length / 60}h`})
                                {toMinutes(endsAt.slice(11, 16)) <= toMinutes(time) && endsAt.slice(0, 10) === date ? ' · Please verify end time' : ''}
                            </span>
                        </div>
                    )}

                    {activeConflicts.length > 0 && (
                        <div
                            role="alert"
                            className="rounded-xl border border-amber-300 bg-amber-50 px-3.5 py-2.5 text-xs text-amber-950 space-y-1"
                        >
                            <div className="flex items-center gap-1.5 font-bold text-amber-900">
                                <AlertTriangle className="size-4 shrink-0 text-amber-700" />
                                <span>
                                    Schedule conflict ({activeConflicts.length}{' '}
                                    {activeConflicts.length === 1 ? 'overlapping meeting' : 'overlapping meetings'})
                                </span>
                            </div>
                            <ul className="list-disc pl-5 space-y-0.5 text-amber-900">
                                {activeConflicts.map((conflict) => (
                                    <li key={conflict.meeting_id}>
                                        <span className="font-semibold">{conflict.title}</span> ({conflict.start_time}–{conflict.end_time})
                                        {conflict.users.length > 0 ? ` — ${conflict.users.join(', ')}` : ''}
                                    </li>
                                ))}
                            </ul>
                        </div>
                    )}

                    {(errors.starts_at || errors.ends_at) && (
                        <p role="alert" className="text-sm font-medium text-destructive">
                            {errors.starts_at ?? errors.ends_at}
                        </p>
                    )}
                </div>
            </div>
        </div>
    );
}

