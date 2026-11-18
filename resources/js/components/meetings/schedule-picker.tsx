import { Calendar, Clock } from 'lucide-react';
import MiniCalendar from '@/components/common/mini-calendar';
import { cn } from '@/lib/utils';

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
};

export default function SchedulePicker({
    startsAt,
    endsAt,
    onChange,
    errors = {},
}: SchedulePickerProps) {
    const date = startsAt.slice(0, 10);
    const time = startsAt.slice(11, 16);
    const length = startsAt && endsAt ? Math.max(15, Math.round((new Date(endsAt).getTime() - new Date(startsAt).getTime()) / 60000)) : 60;
    const lengths = DURATIONS.includes(length) ? DURATIONS : [...DURATIONS, length].sort((a, b) => a - b);

    function update(nextDate: string, nextTime: string, nextLength: number) {
        onChange(`${nextDate}T${nextTime}`, addMinutes(nextDate, nextTime, nextLength));
    }

    return (
        <div className="rounded-2xl border border-blue-200/60 bg-blue-50/30 p-5 space-y-4">
            <div className="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-blue-900">
                <Calendar className="size-3.5" />
                <span>Meeting Schedule & Duration</span>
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
                            {slotsFor(time).map((slot) => (
                                <button
                                    key={slot}
                                    type="button"
                                    aria-pressed={slot === time}
                                    onClick={() => update(date || startsAt.slice(0, 10), slot, length)}
                                    className={cn(
                                        'rounded-lg border px-1 py-1.5 text-center text-xs font-semibold transition-all focus-visible:ring-2 focus-visible:ring-primary focus-visible:outline-none',
                                        slot === time
                                            ? 'border-primary bg-primary text-primary-foreground shadow-xs'
                                            : 'border-border bg-card text-foreground hover:bg-muted',
                                    )}
                                >
                                    {slot}
                                </button>
                            ))}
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

