import { router } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import { Button } from '@/components/shadcn/button';
import { cn } from '@/lib/utils';

type CalendarEvent = {
    id: number;
    employee: string;
    type: string;
    start_date: string;
    end_date: string;
    status: string;
    half_day: boolean;
};

const WEEKDAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
const MAX_CHIPS = 3;

const pad = (value: number) => String(value).padStart(2, '0');
const iso = (date: Date) => `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
const monthKey = (date: Date) => `${date.getFullYear()}-${pad(date.getMonth() + 1)}`;


export default function LeaveCalendar({ params }: { params: Record<string, string> }) {
    const [cursor, setCursor] = useState(() => {
        const now = new Date();
        return new Date(now.getFullYear(), now.getMonth(), 1);
    });
    const [events, setEvents] = useState<CalendarEvent[]>([]);
    const [loading, setLoading] = useState(true);
    const [failed, setFailed] = useState(false);

    const month = monthKey(cursor);
    const paramsKey = JSON.stringify(params);

    useEffect(() => {
        const controller = new AbortController();
        // Same Yajra endpoint as the list, speaking the DataTables protocol: one page of up to 500 rows for this month.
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

        fetch(`/leave/data?${query.toString()}`, {
            credentials: 'same-origin',
            signal: controller.signal,
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        })
            .then((response) => {
                if (!response.ok) {
                    throw new Error(String(response.status));
                }

                return response.json() as Promise<{ data: { cal: CalendarEvent }[] }>;
            })
            .then((body) => setEvents(body.data.map((row) => row.cal)))
            .catch((error: Error) => {
                if (error.name !== 'AbortError') {
                    setFailed(true);
                }
            })
            .finally(() => setLoading(false));

        return () => controller.abort();
    }, [month, paramsKey]);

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
    const title = cursor.toLocaleDateString(undefined, { month: 'long', year: 'numeric' });

    function shift(by: number) {
        setCursor((current) => new Date(current.getFullYear(), current.getMonth() + by, 1));
    }

    return (
        <div className="overflow-hidden rounded-2xl border border-border bg-card">
            <div className="flex flex-wrap items-center justify-between gap-3 px-5 py-4">
                <div className="flex items-center gap-2">
                    <h2 className="mr-2 text-lg font-bold tracking-tight">{title}</h2>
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
                        <span className="size-2.5 rounded-full bg-primary" /> Approved
                    </span>
                    <span className="flex items-center gap-1.5">
                        <span className="size-2.5 rounded-full bg-brand-amber" /> Pending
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
                    const dayEvents = events.filter((event) => event.start_date <= key && event.end_date >= key);

                    return (
                        <div key={key} className={cn('min-h-28 border-b border-border p-2', index % 7 !== 0 && 'border-l', !inMonth && 'bg-background/70')}>
                            <span
                                className={cn(
                                    'inline-grid size-7 place-items-center rounded-full text-[13px] font-semibold',
                                    key === today ? 'bg-primary text-primary-foreground' : inMonth ? 'text-foreground' : 'text-muted-foreground/60',
                                )}
                            >
                                {day.getDate()}
                            </span>

                            <div className="mt-1 space-y-1">
                                {dayEvents.slice(0, MAX_CHIPS).map((event) => (
                                    <button
                                        key={event.id}
                                        type="button"
                                        onClick={() => router.visit(`/leave/${event.id}`)}
                                        title={`${event.employee} · ${event.type}${event.half_day ? ' (half day)' : ''} · ${event.status}`}
                                        className={cn(
                                            'block w-full truncate rounded-md px-1.5 py-0.5 text-left text-[11px] font-semibold focus-visible:ring-[3px] focus-visible:ring-ring/30 focus-visible:outline-none',
                                            event.status === 'pending' ? 'bg-brand-amber-soft text-brand-amber-ink' : 'bg-secondary text-secondary-foreground',
                                        )}
                                    >
                                        {event.employee.split(' ')[0]} · {event.type}
                                    </button>
                                ))}
                                {dayEvents.length > MAX_CHIPS && <p className="px-1 text-[11px] font-medium text-muted-foreground">+{dayEvents.length - MAX_CHIPS} more</p>}
                            </div>
                        </div>
                    );
                })}
            </div>
        </div>
    );
}
