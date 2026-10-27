import { Link, router } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, X } from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';
import { initialsOf } from '@/components/common/detail-header';
import { Button } from '@/components/shadcn/button';
import { HoverCard, HoverCardContent, HoverCardTrigger, Popover, PopoverClose, PopoverContent, PopoverTrigger } from '@/components/shadcn/popover';
import { cn } from '@/lib/utils';

export type CalendarEvent = {
    id: number;
    employee: string;
    employee_number: string;
    unit: string | null;
    type: string;
    days: number;
    day_counting: string;
    start_date: string;
    end_date: string;
    status: string;
    half_day: boolean;
};

const WEEKDAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];

/** Up to this many people are listed in a day; beyond it the last slot becomes "+N more" (like Google Calendar). */
const MAX_VISIBLE = 4;

const pad = (value: number) => String(value).padStart(2, '0');
const iso = (date: Date) => `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
const monthKey = (date: Date) => `${date.getFullYear()}-${pad(date.getMonth() + 1)}`;
const parse = (date: string) => new Date(`${date}T00:00:00`);
const short = (date: string) => parse(date).toLocaleDateString('en-GB', { weekday: 'short', day: 'numeric', month: 'short' });
const typeLabel = (name: string) => name.replace(/\s+leave$/i, '');
const firstName = (name: string) => name.split(' ')[0];
const dayWord = (value: number) => (value === 1 ? 'day' : 'days');

const dayLabel = (event: CalendarEvent) =>
    event.half_day ? 'half day' : `${Number.isInteger(event.days) ? event.days : event.days.toFixed(1)} ${event.day_counting === 'calendar_days' ? 'calendar' : 'working'} ${dayWord(event.days)}`;

const rangeLabel = (event: CalendarEvent) => {
    if (event.start_date === event.end_date) {
        return short(event.start_date);
    }

    const start = parse(event.start_date);
    const end = parse(event.end_date);
    const sameMonth = start.getMonth() === end.getMonth() && start.getFullYear() === end.getFullYear();

    return sameMonth
        ? `${start.toLocaleDateString('en-GB', { weekday: 'short', day: 'numeric' })} to ${end.toLocaleDateString('en-GB', { weekday: 'short', day: 'numeric', month: 'short' })}`
        : `${short(event.start_date)} to ${short(event.end_date)}`;
};

const statusStyles = (status: string) => (status === 'pending' ? 'bg-brand-amber-soft text-brand-amber-ink' : 'bg-secondary text-secondary-foreground');

function StatusPill({ status }: { status: string }) {
    return (
        <span className={cn('inline-flex h-6 items-center gap-1.5 rounded-full px-2.5 text-xs font-semibold capitalize', status === 'pending' ? 'bg-brand-amber-soft text-brand-amber-ink' : 'bg-emerald-50 text-emerald-700')}>
            <span aria-hidden className="size-1.5 rounded-full bg-current" />
            {status}
        </span>
    );
}

/** One person's leave on one day: a chip that shows full details on hover or keyboard focus. */
function EventChip({ event }: { event: CalendarEvent }) {
    return (
        <HoverCard>
            <HoverCardTrigger asChild>
                <button
                    type="button"
                    onClick={() => router.visit(`/leave/${event.id}`)}
                    className={cn(
                        'block w-full truncate rounded-md px-2 py-1 text-left text-xs font-semibold focus-visible:ring-[3px] focus-visible:ring-ring/30 focus-visible:outline-none',
                        statusStyles(event.status),
                    )}
                >
                    {firstName(event.employee)} · {typeLabel(event.type)}
                </button>
            </HoverCardTrigger>
            <HoverCardContent className="w-80 p-4" side="bottom" align="start">
                <LeaveDetails event={event} />
            </HoverCardContent>
        </HoverCard>
    );
}

/** The details of one person's leave, shared by the chip hover card and the busy-day list. */
function LeaveDetails({ event }: { event: CalendarEvent }) {
    return (
        <>
            <div className="flex items-center gap-3">
                <span className="grid size-10 shrink-0 place-items-center rounded-full bg-secondary text-sm font-bold text-secondary-foreground">{initialsOf(event.employee)}</span>
                <div className="min-w-0">
                    <p className="truncate text-lg leading-tight font-bold">{event.employee}</p>
                    <p className="truncate text-sm text-muted-foreground">
                        {event.employee_number}
                        {event.unit ? ` · ${event.unit}` : ''}
                    </p>
                </div>
            </div>
            <div className="mt-3 flex items-center justify-between gap-2">
                <span className="inline-flex h-6 items-center rounded-md bg-muted px-2 text-xs font-semibold text-[#33466b]">{event.type}</span>
                <StatusPill status={event.status} />
            </div>
            <p className="mt-3 text-sm text-muted-foreground">
                {rangeLabel(event)} · {dayLabel(event)}
            </p>
        </>
    );
}

/**
 * "Thu 22 Oct · 7 away": everyone on leave that day, for days too busy to list in the cell.
 * It opens when the pointer rests on "+N more" (or on click / Enter, which also keeps it open), and hovering or focusing
 * a person inside shows that person's full details in a panel at the bottom of the same popover.
 */
function DayPopover({ date, events, onOpenDay, count }: { date: string; events: CalendarEvent[]; onOpenDay?: (date: string) => void; count: number }) {
    const [open, setOpen] = useState(false);
    const [pinned, setPinned] = useState(false);
    const [active, setActive] = useState<CalendarEvent | null>(null);
    const timer = useRef<ReturnType<typeof setTimeout> | null>(null);

    const cancelClose = () => {
        if (timer.current) {
            clearTimeout(timer.current);
            timer.current = null;
        }
    };
    const hoverOpen = () => {
        cancelClose();
        setOpen(true);
    };
    const hoverClose = () => {
        cancelClose();
        timer.current = setTimeout(() => {
            if (!pinned) {
                setOpen(false);
                setActive(null);
            }
        }, 160);
    };

    useEffect(() => cancelClose, []);

    function change(next: boolean) {
        setOpen(next);

        if (!next) {
            setPinned(false);
            setActive(null);
        }
    }

    return (
        <Popover open={open} onOpenChange={change}>
            <PopoverTrigger asChild>
                <button
                    type="button"
                    onMouseEnter={hoverOpen}
                    onMouseLeave={hoverClose}
                    onClick={(event) => {
                        event.preventDefault();
                        setPinned(true);
                        setOpen(true);
                    }}
                    className="block w-full rounded-md px-2 py-1 text-left text-xs font-semibold text-primary hover:bg-secondary focus-visible:ring-[3px] focus-visible:ring-ring/30 focus-visible:outline-none"
                >
                    +{count} more
                </button>
            </PopoverTrigger>
            <PopoverContent
                className="w-[22rem] p-0"
                align="start"
                onMouseEnter={hoverOpen}
                onMouseLeave={hoverClose}
                onOpenAutoFocus={(event) => {
                    if (!pinned) {
                        event.preventDefault();
                    }
                }}
            >
                <div className="flex items-center justify-between border-b border-border px-5 py-3.5">
                    <h3 className="text-lg font-bold tracking-tight">
                        {short(date)} · {events.length} away
                    </h3>
                    <PopoverClose aria-label="Close" className="grid size-8 place-items-center rounded-lg text-muted-foreground hover:bg-secondary hover:text-secondary-foreground">
                        <X className="size-4" />
                    </PopoverClose>
                </div>

                <ul className="max-h-60 overflow-y-auto py-1.5" onMouseLeave={() => setActive(null)}>
                    {events.map((event) => (
                        <li key={event.id}>
                            <Link
                                href={`/leave/${event.id}`}
                                onMouseEnter={() => setActive(event)}
                                onFocus={() => setActive(event)}
                                className={cn('flex items-center gap-3 px-5 py-2 focus-visible:outline-none', active?.id === event.id ? 'bg-secondary/70' : 'hover:bg-secondary/60')}
                            >
                                <span className="grid size-7 shrink-0 place-items-center rounded-full bg-secondary text-[10px] font-bold text-secondary-foreground">{initialsOf(event.employee)}</span>
                                <span className="min-w-0 flex-1 truncate text-sm">
                                    <span className="font-bold">{event.employee}</span> <span className="text-muted-foreground">{typeLabel(event.type)}</span>
                                </span>
                                <span
                                    role="img"
                                    aria-label={event.status}
                                    title={event.status}
                                    className={cn('size-2.5 shrink-0 rounded-full', event.status === 'pending' ? 'bg-brand-amber' : 'bg-primary')}
                                />
                            </Link>
                        </li>
                    ))}
                </ul>

                <div className="border-t border-border bg-background/60 px-5 py-4" aria-live="polite">
                    {active ? <LeaveDetails event={active} /> : <p className="text-sm text-muted-foreground">Hover or focus a person to see their leave details.</p>}
                </div>

                {onOpenDay && (
                    <div className="border-t border-border px-5 py-3">
                        <button
                            type="button"
                            className="text-sm font-semibold text-primary hover:underline"
                            onClick={() => {
                                change(false);
                                onOpenDay(date);
                            }}
                        >
                            Open this day
                        </button>
                    </div>
                )}
            </PopoverContent>
        </Popover>
    );
}

type Props = {
    params: Record<string, string>;
    showPending?: boolean;
    /** Called by "Open this day" in the busy-day popover. */
    onOpenDay?: (date: string) => void;
};

export default function LeaveCalendar({ params, showPending = true, onOpenDay }: Props) {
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

    const visible = useMemo(
        () =>
            events
                .filter((event) => showPending || event.status !== 'pending')
                // Approved first, then by name, so the same person sits in the same slot as the days go by.
                .sort((a, b) => Number(a.status === 'pending') - Number(b.status === 'pending') || a.employee.localeCompare(b.employee)),
        [events, showPending],
    );

    const today = iso(new Date());
    const title = cursor.toLocaleDateString('en-GB', { month: 'long', year: 'numeric' });

    function shift(by: number) {
        setCursor((current) => new Date(current.getFullYear(), current.getMonth() + by, 1));
    }

    return (
        <div className="overflow-hidden rounded-2xl border border-border bg-card">
            <div className="flex flex-wrap items-center justify-between gap-3 px-7 py-5">
                <div className="flex items-center gap-2">
                    <h2 className="mr-3 text-2xl font-bold tracking-tight">{title}</h2>
                    <Button variant="outline" size="icon" className="size-9" onClick={() => shift(-1)} aria-label="Previous month">
                        <ChevronLeft />
                    </Button>
                    <Button variant="outline" size="icon" className="size-9" onClick={() => shift(1)} aria-label="Next month">
                        <ChevronRight />
                    </Button>
                    <Button variant="outline" onClick={() => setCursor(new Date(new Date().getFullYear(), new Date().getMonth(), 1))}>
                        Today
                    </Button>
                </div>
                <div className="flex items-center gap-5 text-sm font-medium">
                    <span className="flex items-center gap-1.5 text-primary">
                        <span aria-hidden className="size-2 rounded-full bg-primary" /> Approved
                    </span>
                    <span className="flex items-center gap-1.5 text-brand-amber-ink">
                        <span aria-hidden className="size-2 rounded-full bg-brand-amber" /> Pending
                    </span>
                </div>
            </div>

            {failed && (
                <p role="alert" className="border-t border-border bg-brand-amber-soft px-5 py-3 text-sm text-brand-amber-ink">
                    The calendar could not be loaded. Refresh the page and try again.
                </p>
            )}

            <div className="grid grid-cols-7 border-y border-border bg-background text-center text-sm font-semibold tracking-wide text-muted-foreground uppercase">
                {WEEKDAYS.map((day) => (
                    <div key={day} className="py-3">
                        {day}
                    </div>
                ))}
            </div>

            <div className={cn('grid grid-cols-7 transition-opacity', loading && 'opacity-60')} aria-busy={loading}>
                {days.map((day, index) => {
                    const key = iso(day);
                    const inMonth = day.getMonth() === cursor.getMonth();
                    const dayEvents = visible.filter((event) => event.start_date <= key && event.end_date >= key);
                    const overflow = dayEvents.length > MAX_VISIBLE;
                    const shown = overflow ? dayEvents.slice(0, MAX_VISIBLE - 1) : dayEvents;

                    return (
                        <div key={key} className={cn('min-h-32 min-w-0 border-b border-border p-2', index % 7 !== 0 && 'border-l', !inMonth && 'bg-background/70')}>
                            <span
                                className={cn(
                                    'inline-grid size-8 place-items-center rounded-full text-[15px] font-semibold',
                                    key === today ? 'bg-primary text-primary-foreground' : inMonth ? 'text-foreground' : 'text-muted-foreground/60',
                                )}
                            >
                                {day.getDate()}
                            </span>

                            <div className="mt-1 space-y-1">
                                {shown.map((event) => (
                                    <EventChip key={event.id} event={event} />
                                ))}
                                {overflow && <DayPopover date={key} events={dayEvents} count={dayEvents.length - shown.length} onOpenDay={onOpenDay} />}
                            </div>
                        </div>
                    );
                })}
            </div>
        </div>
    );
}