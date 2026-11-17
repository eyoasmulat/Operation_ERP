import { router } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, Plus } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import MeetingEventHoverCard, { type MeetingHoverData } from '../../components/meetings/meeting-event-hover-card';
import { Button } from '../../components/shadcn/button';
import { cn } from '../../lib/utils';

type CalendarMeeting = MeetingHoverData & {
    id: number;
    title: string;
    date: string;
    start: string;
    end: string | null;
    status: string;
};

const WEEKDAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
const MAX_CHIPS = 3;

const pad = (value: number) => String(value).padStart(2, '0');
const iso = (date: Date) => `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;


export default function MeetingCalendar({
    params,
    reloadKey = 0,
    onSchedule,
}: {
    params: Record<string, string>;
    reloadKey?: number;
    onSchedule?: (date: string) => void;
}) {
    const [cursor, setCursor] = useState(() => {
        const now = new Date();
        return new Date(now.getFullYear(), now.getMonth(), 1);
    });
    const [meetings, setMeetings] = useState<CalendarMeeting[]>([]);
    const [loading, setLoading] = useState(true);
    const [failed, setFailed] = useState(false);

    const month = `${cursor.getFullYear()}-${pad(cursor.getMonth() + 1)}`;
    const paramsKey = JSON.stringify(params);

    useEffect(() => {
        const controller = new AbortController();
        const query = new URLSearchParams({
            ...JSON.parse(paramsKey),
            month,
            calendar: '1',
            draw: '1',
            start: '0',
            length: '500',
            'columns[0][data]': 'cal',
            'columns[0][name]': 'cal',
            'columns[0][searchable]': 'false',
            'columns[0][orderable]': 'false',
        });

        setLoading(true);
        setFailed(false);

        fetch(`/meetings/data?${query.toString()}`, {
            credentials: 'same-origin',
            signal: controller.signal,
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        })
            .then((response) => {
                if (!response.ok) {
                    throw new Error(String(response.status));
                }

                return response.json() as Promise<{ data: { cal: CalendarMeeting }[] }>;
            })
            .then((body) => setMeetings(body.data.map((row) => row.cal)))
            .catch((error: Error) => {
                if (error.name !== 'AbortError') {
                    setFailed(true);
                }
            })
            .finally(() => setLoading(false));

        return () => controller.abort();
    }, [month, paramsKey, reloadKey]);

    const days = useMemo(() => {
        const first = new Date(cursor.getFullYear(), cursor.getMonth(), 1);
        const last = new Date(cursor.getFullYear(), cursor.getMonth() + 1, 0);
        const start = new Date(first.getFullYear(), first.getMonth(), 1 - first.getDay());
        const end = new Date(last.getFullYear(), last.getMonth(), last.getDate() + (6 - last.getDay()));
        const list: Date[] = [];

        for (let day = new Date(start); day <= end; day = new Date(day.getFullYear(), day.getMonth(), day.getDate() + 1)) {
            list.push(day);
        }

        return list;
    }, [cursor]);

    const today = iso(new Date());
    const shift = (by: number) => setCursor((current) => new Date(current.getFullYear(), current.getMonth() + by, 1));

    return (
        <div className="overflow-hidden rounded-2xl border border-border bg-card">
            <div className="flex flex-wrap items-center justify-between gap-3 px-5 py-4">
                <div className="flex items-center gap-2">
                    <h2 className="mr-2 text-lg font-bold tracking-tight">{cursor.toLocaleDateString(undefined, { month: 'long', year: 'numeric' })}</h2>
                    <Button variant="outline" size="icon" className="size-8" onClick={() => shift(-1)} aria-label="Previous month">
                        <ChevronLeft />
                    </Button>
                    <Button variant="outline" size="icon" className="size-8" onClick={() => shift(1)} aria-label="Next month">
                        <ChevronRight />
                    </Button>
                    <Button variant="outline" size="sm" onClick={() => setCursor(new Date(new Date().getFullYear(), new Date().getMonth(), 1))}>
                        Today
                    </Button>
                </div>
                <div className="flex items-center gap-4 text-xs text-muted-foreground">
                    <span className="flex items-center gap-1.5">
                        <span className="size-2.5 rounded-full bg-primary" /> Upcoming
                    </span>
                    <span className="flex items-center gap-1.5">
                        <span className="size-2.5 rounded-full bg-muted-foreground/50" /> Past or cancelled
                    </span>
                </div>
            </div>

            {failed && (
                <p role="alert" className="border-t border-border bg-brand-amber-soft px-5 py-3 text-sm text-brand-amber-ink">
                    The calendar could not be loaded. Refresh the page and try again.
                </p>
            )}

            <div className="grid grid-cols-7 border-y border-border bg-background text-center text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                {WEEKDAYS.map((day) => (
                    <div key={day} className="py-2.5">
                        {day}
                    </div>
                ))}
            </div>

            <div className={cn('grid grid-cols-7 transition-opacity', loading && 'opacity-60')} aria-busy={loading}>
                {days.map((day, index) => {
                    const key = iso(day);
                    const inMonth = day.getMonth() === cursor.getMonth();
                    const items = meetings.filter((meeting) => meeting.date === key).sort((a, b) => a.start.localeCompare(b.start));

                    return (
                        <div key={key} className={cn('group min-h-32 border-b border-border p-2', index % 7 !== 0 && 'border-l', !inMonth && 'bg-background/70')}>
                            <div className="flex items-center justify-between">
                                <span
                                    className={cn(
                                        'inline-grid size-7 place-items-center rounded-full text-[13px] font-semibold',
                                        key === today ? 'bg-primary text-primary-foreground' : inMonth ? 'text-foreground' : 'text-muted-foreground/60',
                                    )}
                                >
                                    {day.getDate()}
                                </span>
                                {onSchedule && key >= today && (
                                    <button
                                        type="button"
                                        onClick={() => onSchedule(key)}
                                        aria-label={`Schedule a meeting on ${key}`}
                                        className="grid size-6 place-items-center rounded-md text-muted-foreground opacity-0 transition hover:bg-secondary hover:text-primary focus-visible:opacity-100 focus-visible:ring-[3px] focus-visible:ring-ring/30 focus-visible:outline-none group-hover:opacity-100"
                                    >
                                        <Plus className="size-4" />
                                    </button>
                                )}
                            </div>

                            <div className="mt-1 space-y-1">
                                {items.slice(0, MAX_CHIPS).map((meeting) => {
                                    const quiet = meeting.status === 'cancelled' || meeting.date < today;

                                    return (
                                        <MeetingEventHoverCard key={meeting.id} data={meeting}>
                                            <button
                                                type="button"
                                                onClick={() => router.visit(`/meetings/${meeting.id}`)}
                                                className={cn(
                                                    'block w-full truncate rounded-md px-1.5 py-0.5 text-left text-[11px] font-semibold focus-visible:ring-[3px] focus-visible:ring-ring/30 focus-visible:outline-none cursor-pointer',
                                                    quiet ? 'bg-muted text-muted-foreground' : 'bg-secondary text-secondary-foreground',
                                                    meeting.status === 'cancelled' && 'line-through',
                                                )}
                                            >
                                                {meeting.start} {meeting.title}
                                            </button>
                                        </MeetingEventHoverCard>
                                    );
                                })}
                                {items.length > MAX_CHIPS && <p className="px-1 text-[11px] font-medium text-muted-foreground">+{items.length - MAX_CHIPS} more</p>}
                            </div>
                        </div>
                    );
                })}
            </div>
        </div>
    );
}
