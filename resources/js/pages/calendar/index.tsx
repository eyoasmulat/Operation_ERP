import { Head, Link, router } from '@inertiajs/react';
import {
    AlertCircle,
    Building2,
    Calendar as CalendarIcon,
    CalendarDays,
    CheckCircle2,
    ChevronLeft,
    ChevronRight,
    Clock,
    ExternalLink,
    Filter,
    Grid3X3,
    Layers,
    List,
    MapPin,
    Plus,
    Search,
    Ticket as TicketIcon,
    User,
    Users,
    Video,
    X,
} from 'lucide-react';
import { type KeyboardEvent, type ReactNode, useEffect, useMemo, useState } from 'react';
import PageHeader from '@/components/common/page-header';
import { Badge } from '@/components/shadcn/badge';
import { Button } from '@/components/shadcn/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/shadcn/dialog';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/shadcn/select';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';

export type CalendarEvent = {
    id: string;
    source_id: number;
    source_type: 'activity' | 'meeting' | 'task' | 'ticket' | 'leave' | 'holiday';
    title: string;
    type: string;
    sub_type?: string;
    status: string;
    date: string | null;
    start: string | null;
    end: string | null;
    all_day: boolean;
    description: string | null;
    location: string | null;
    url: string | null;
    meta?: {
        activity_number?: string;
        meeting_number?: string;
        task_number?: string;
        ticket_number?: string;
        priority?: string;
        severity?: string;
        meeting_mode?: string;
        related_name?: string | null;
        project_name?: string | null;
        organizer_name?: string | null;
        owner_name?: string | null;
        assigned_name?: string | null;
        client?: string | null;
        sla_status?: string | null;
        days?: number;
    };
};

export type ViewableUser = {
    id: number;
    name: string;
    email: string;
    job_title: string | null;
    unit_name: string | null;
};

type Props = {
    initialEvents: CalendarEvent[];
    month: string;
    today: string;
    counts: {
        today: number;
    };
    viewableUsers?: ViewableUser[];
    selectedUserId?: number | null;
    selectedUser?: {
        id: number;
        name: string;
        job_title?: string | null;
        unit_name?: string | null;
    } | null;
    currentUser?: {
        id: number;
        name: string;
    };
    can: {
        createMeeting: boolean;
        createTask: boolean;
        createTicket: boolean;
        createTicketUrl?: string;
        createActivity: boolean;
    };
};

const WEEKDAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
const MAX_CHIPS = 3;

const pad = (v: number) => String(v).padStart(2, '0');
const toIso = (d: Date) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;

function formatTime(isoStr: string | null): string {
    if (!isoStr) return '';
    try {
        const d = new Date(isoStr);
        return d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
    } catch {
        return '';
    }
}

function formatDateFull(isoStr: string | null): string {
    if (!isoStr) return 'Unscheduled';
    try {
        const parts = isoStr.split('-');
        if (parts.length === 3) {
            const d = new Date(Number(parts[0]), Number(parts[1]) - 1, Number(parts[2]));
            return d.toLocaleDateString('en-US', {
                weekday: 'short',
                month: 'short',
                day: 'numeric',
                year: 'numeric',
            });
        }
        return new Date(isoStr).toLocaleDateString('en-US', {
            weekday: 'short',
            month: 'short',
            day: 'numeric',
            year: 'numeric',
        });
    } catch {
        return isoStr;
    }
}

const typeConfig: Record<
    string,
    { label: string; bg: string; text: string; border: string; dot: string }
> = {
    activity: {
        label: 'Activity',
        bg: 'bg-indigo-50 dark:bg-indigo-950/40',
        text: 'text-indigo-700 dark:text-indigo-300',
        border: 'border-indigo-200 dark:border-indigo-800',
        dot: 'bg-indigo-500',
    },
    meeting: {
        label: 'Meeting',
        bg: 'bg-sky-50 dark:bg-sky-950/40',
        text: 'text-sky-700 dark:text-sky-300',
        border: 'border-sky-200 dark:border-sky-800',
        dot: 'bg-sky-500',
    },
    task: {
        label: 'Task',
        bg: 'bg-emerald-50 dark:bg-emerald-950/40',
        text: 'text-emerald-700 dark:text-emerald-300',
        border: 'border-emerald-200 dark:border-emerald-800',
        dot: 'bg-emerald-500',
    },
    ticket: {
        label: 'Ticket',
        bg: 'bg-amber-50 dark:bg-amber-950/40',
        text: 'text-amber-800 dark:text-amber-300',
        border: 'border-amber-200 dark:border-amber-800',
        dot: 'bg-amber-500',
    },
    leave: {
        label: 'Leave',
        bg: 'bg-rose-50 dark:bg-rose-950/40',
        text: 'text-rose-700 dark:text-rose-300',
        border: 'border-rose-200 dark:border-rose-800',
        dot: 'bg-rose-500',
    },
    holiday: {
        label: 'Holiday',
        bg: 'bg-slate-100 dark:bg-slate-800/60',
        text: 'text-slate-700 dark:text-slate-300',
        border: 'border-slate-300 dark:border-slate-700',
        dot: 'bg-slate-400',
    },
};

export default function CalendarIndex({
    initialEvents,
    month: initialMonth,
    today,
    counts,
    viewableUsers = [],
    selectedUserId: initialSelectedUserId = null,
    selectedUser = null,
    currentUser,
    can,
}: Props) {
    const [cursor, setCursor] = useState(() => {
        if (typeof window !== 'undefined') {
            const urlMonth = new URL(window.location.href).searchParams.get('month');
            if (urlMonth && /^\d{4}-\d{2}$/.test(urlMonth)) {
                const [y, m] = urlMonth.split('-').map(Number);
                return new Date(y, m - 1, 1);
            }
        }
        const [y, m] = initialMonth.split('-').map(Number);
        return new Date(y, m - 1, 1);
    });

    const [selectedUserId, setSelectedUserId] = useState<number | null>(() => {
        if (typeof window !== 'undefined') {
            const urlUserId = new URL(window.location.href).searchParams.get('user_id');
            if (urlUserId && /^\d+$/.test(urlUserId)) {
                return Number(urlUserId);
            }
        }
        return initialSelectedUserId;
    });

    useEffect(() => {
        setSelectedUserId(initialSelectedUserId);
    }, [initialSelectedUserId]);

    const [events, setEvents] = useState<CalendarEvent[]>(initialEvents);
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [fetchNonce, setFetchNonce] = useState(0);
    const [viewMode, setViewMode] = useState<'month' | 'week' | 'agenda'>('month');
    const [selectedDate, setSelectedDate] = useState<string>(() => {
        const activeMonthStr = `${cursor.getFullYear()}-${pad(cursor.getMonth() + 1)}`;
        return today.startsWith(activeMonthStr) ? today : `${activeMonthStr}-01`;
    });
    const [searchQuery, setSearchQuery] = useState('');
    const [selectedTypes, setSelectedTypes] = useState<string[]>([]);
    const [activeEvent, setActiveEvent] = useState<CalendarEvent | null>(null);

    const activeMonth = `${cursor.getFullYear()}-${pad(cursor.getMonth() + 1)}`;
    const monthName = cursor.toLocaleDateString('en-US', { month: 'long', year: 'numeric' });
    const monthShort = cursor.toLocaleDateString('en-US', { month: 'short' });

    // Fetch month events whenever the cursor changes or selected user changes
    useEffect(() => {
        if (fetchNonce === 0 && activeMonth === initialMonth && events === initialEvents) {
            return;
        }

        let isAborted = false;
        setLoading(true);
        setError(null);

        const controller = new AbortController();
        const params = new URLSearchParams({
            month: activeMonth,
        });
        if (selectedUserId) {
            params.set('user_id', String(selectedUserId));
        }

        fetch(`/calendar/events?${params.toString()}`, {
            signal: controller.signal,
            headers: { Accept: 'application/json' },
        })
            .then((res) => {
                if (!res.ok) throw new Error(`Server returned HTTP ${res.status}`);
                return res.json() as Promise<{ data: CalendarEvent[] }>;
            })
            .then((json) => {
                setEvents(json.data ?? []);
            })
            .catch((err) => {
                if (err.name === 'AbortError') {
                    isAborted = true;
                    return;
                }
                console.error('Calendar events fetch error', err);
                setError('Unable to load calendar events for this month. Please check your connection or retry.');
            })
            .finally(() => {
                if (!isAborted) {
                    setLoading(false);
                }
            });

        return () => {
            isAborted = true;
            controller.abort();
        };
    }, [activeMonth, initialMonth, initialEvents, fetchNonce, selectedUserId]);

    // Calendar grid dates computation
    const calendarDays = useMemo(() => {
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

    // Current week dates for week view
    const weekDays = useMemo(() => {
        const sel = new Date(selectedDate);
        const dayOfWeek = Number.isNaN(sel.getTime()) ? new Date().getDay() : sel.getDay();
        const base = Number.isNaN(sel.getTime()) ? new Date() : sel;

        const start = new Date(base.getFullYear(), base.getMonth(), base.getDate() - dayOfWeek);
        const list: Date[] = [];
        for (let i = 0; i < 7; i++) {
            list.push(new Date(start.getFullYear(), start.getMonth(), start.getDate() + i));
        }
        return list;
    }, [selectedDate]);

    // Filtered events
    const filteredEvents = useMemo(() => {
        return events.filter((ev) => {
            if (selectedTypes.length > 0 && !selectedTypes.includes(ev.source_type)) {
                return false;
            }
            if (searchQuery.trim()) {
                const q = searchQuery.toLowerCase();
                const matchTitle = ev.title.toLowerCase().includes(q);
                const matchDesc = ev.description?.toLowerCase().includes(q);
                const matchClient = ev.meta?.related_name?.toLowerCase().includes(q) || ev.meta?.client?.toLowerCase().includes(q);
                if (!matchTitle && !matchDesc && !matchClient) {
                    return false;
                }
            }
            return true;
        });
    }, [events, selectedTypes, searchQuery]);

    // Dynamic stats computed reactively for the currently active month
    const dynamicCounts = useMemo(() => {
        const monthActiveCount = events.filter((ev) => ev.date?.startsWith(activeMonth)).length;
        const upcomingCount = events.filter((ev) => Boolean(ev.date && ev.date >= today && ev.date.startsWith(activeMonth))).length;

        return {
            month: monthActiveCount,
            upcoming: upcomingCount,
        };
    }, [events, today, activeMonth]);

    // Selected day's events
    const selectedDayEvents = useMemo(() => {
        return filteredEvents
            .filter((ev) => ev.date === selectedDate)
            .sort((a, b) => {
                if (a.all_day && !b.all_day) return -1;
                if (!a.all_day && b.all_day) return 1;
                return (a.start ?? '').localeCompare(b.start ?? '');
            });
    }, [filteredEvents, selectedDate]);

    // Agenda view grouped by date
    const agendaGroups = useMemo(() => {
        const groups: Record<string, CalendarEvent[]> = {};
        for (const ev of filteredEvents) {
            const d = ev.date ?? 'Unscheduled';
            if (!groups[d]) groups[d] = [];
            groups[d].push(ev);
        }
        return Object.entries(groups).sort(([a], [b]) => a.localeCompare(b));
    }, [filteredEvents]);

    function shiftMonth(by: number) {
        setCursor((c) => {
            const next = new Date(c.getFullYear(), c.getMonth() + by, 1);
            const nextMonthStr = `${next.getFullYear()}-${pad(next.getMonth() + 1)}`;
            if (typeof window !== 'undefined') {
                const url = new URL(window.location.href);
                url.searchParams.set('month', nextMonthStr);
                if (selectedUserId) {
                    url.searchParams.set('user_id', String(selectedUserId));
                } else {
                    url.searchParams.delete('user_id');
                }
                window.history.replaceState(null, '', url.toString());
            }
            // Move selectedDate to today if within new month, otherwise 1st of that month
            if (today.startsWith(nextMonthStr)) {
                setSelectedDate(today);
            } else {
                setSelectedDate(`${nextMonthStr}-01`);
            }
            return next;
        });
    }

    function jumpToday() {
        const now = new Date();
        const thisMonthStr = `${now.getFullYear()}-${pad(now.getMonth() + 1)}`;
        setCursor(new Date(now.getFullYear(), now.getMonth(), 1));
        setSelectedDate(today);
        if (typeof window !== 'undefined') {
            const url = new URL(window.location.href);
            url.searchParams.set('month', thisMonthStr);
            if (selectedUserId) {
                url.searchParams.set('user_id', String(selectedUserId));
            } else {
                url.searchParams.delete('user_id');
            }
            window.history.replaceState(null, '', url.toString());
        }
    }

    function handleUserChange(val: string) {
        const nextUserId = val === 'me' ? null : Number(val);
        setSelectedUserId(nextUserId);

        const params: Record<string, string> = { month: activeMonth };
        if (nextUserId) {
            params.user_id = String(nextUserId);
        }

        router.get('/calendar', params, {
            preserveScroll: true,
            preserveState: false,
        });
    }

    function toggleType(typeKey: string) {
        setSelectedTypes((current) =>
            current.includes(typeKey) ? current.filter((k) => k !== typeKey) : [...current, typeKey],
        );
    }

    function openEventOnKeyDown(ev: CalendarEvent) {
        return (e: KeyboardEvent<HTMLDivElement>): void => {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                setActiveEvent(ev);
            }
        };
    }

    return (
        <>
            <Head
                title={
                    selectedUser
                        ? `${selectedUser.name}'s Calendar · Team Schedule`
                        : 'My Calendar · Activities & Schedule'
                }
            />

            <div className="space-y-6">
                <PageHeader
                    title={selectedUser ? `${selectedUser.name}'s Calendar` : 'My Calendar'}
                    description={
                        selectedUser
                            ? `Viewing schedule, activities, and commitments for ${selectedUser.name}${selectedUser.job_title ? ` (${selectedUser.job_title})` : ''}${selectedUser.unit_name ? ` · ${selectedUser.unit_name}` : ''}.`
                            : 'View and track your scheduled activities, meetings, tasks, and deadlines in one central timeline.'
                    }
                    actions={
                        <div className="flex flex-wrap items-center gap-2">
                            {can.createActivity && (
                                <Button asChild size="sm" variant="outline" className="rounded-xl">
                                    <Link href="/crm/activities">
                                        <Plus className="mr-1.5 size-3.5" /> Log CRM Activity
                                    </Link>
                                </Button>
                            )}
                            {can.createMeeting && (
                                <Button asChild size="sm" variant="outline" className="rounded-xl">
                                    <Link href="/meetings/create">
                                        <Plus className="mr-1.5 size-3.5" /> Schedule Meeting
                                    </Link>
                                </Button>
                            )}
                            {can.createTask && (
                                <Button asChild size="sm" variant="outline" className="rounded-xl">
                                    <Link href="/tasks/create">
                                        <Plus className="mr-1.5 size-3.5" /> New Task
                                    </Link>
                                </Button>
                            )}
                            {can.createTicket && (
                                <Button asChild size="sm" className="rounded-xl">
                                    <Link href={can.createTicketUrl || '/tickets/create'}>
                                        <Plus className="mr-1.5 size-3.5" /> New Ticket
                                    </Link>
                                </Button>
                            )}
                        </div>
                    }
                />

                {/* Subordinate / Team Member Calendar Banner */}
                {selectedUser && (
                    <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-sky-200 bg-sky-50/80 p-4 shadow-2xs dark:border-sky-900/60 dark:bg-sky-950/30">
                        <div className="flex items-center gap-3">
                            <div className="grid size-10 shrink-0 place-items-center rounded-xl bg-sky-600/15 font-bold text-sky-700 dark:bg-sky-400/15 dark:text-sky-300">
                                <Users className="size-5" />
                            </div>
                            <div>
                                <div className="flex items-center gap-2">
                                    <span className="text-xs font-bold text-sky-900 dark:text-sky-200">
                                        Viewing Team Member Calendar
                                    </span>
                                    <Badge
                                        variant="outline"
                                        className="border-sky-300 bg-sky-100/70 text-[10px] font-semibold text-sky-800 dark:border-sky-700 dark:bg-sky-900/50 dark:text-sky-200"
                                    >
                                        Manager / Lead View
                                    </Badge>
                                </div>
                                <p className="mt-0.5 text-sm font-bold text-foreground">
                                    {selectedUser.name}
                                    {selectedUser.job_title && (
                                        <span className="ml-1.5 text-xs font-normal text-muted-foreground">
                                            · {selectedUser.job_title}
                                        </span>
                                    )}
                                    {selectedUser.unit_name && (
                                        <span className="ml-1 text-xs font-normal text-muted-foreground">
                                            ({selectedUser.unit_name})
                                        </span>
                                    )}
                                </p>
                            </div>
                        </div>

                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() => handleUserChange('me')}
                            className="h-8 rounded-xl border-sky-300 bg-card text-xs font-semibold text-foreground hover:bg-sky-100 dark:border-sky-800 dark:hover:bg-sky-900/40"
                        >
                            <X className="mr-1.5 size-3.5" /> Return to My Calendar
                        </Button>
                    </div>
                )}

                {/* Top Stat Overview Bar (Reactive to active month) */}
                <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                    <div className="rounded-2xl border border-border bg-card p-4 shadow-2xs">
                        <div className="flex items-center justify-between">
                            <span className="text-xs font-semibold text-muted-foreground">
                                {selectedUser ? `${selectedUser.name.split(' ')[0]}'s Today` : "Today's Schedule"}
                            </span>
                            <span className="grid size-6 place-items-center rounded-full bg-primary/10 text-xs font-bold text-primary">
                                {counts.today}
                            </span>
                        </div>
                        <p className="mt-2 text-2xl font-black tracking-tight text-foreground">{counts.today} events</p>
                        <p className="text-[11px] text-muted-foreground">
                            {selectedUser ? `Scheduled today for ${selectedUser.name.split(' ')[0]}` : 'Scheduled for today'}
                        </p>
                    </div>

                    <div className="rounded-2xl border border-border bg-card p-4 shadow-2xs">
                        <div className="flex items-center justify-between">
                            <span className="text-xs font-semibold text-muted-foreground">Month Overview ({monthShort})</span>
                            <CalendarDays className="size-4 text-sky-600" />
                        </div>
                        <p className="mt-2 text-2xl font-black tracking-tight text-foreground">{dynamicCounts.month} items</p>
                        <p className="text-[11px] text-muted-foreground">
                            {selectedUser ? `Commitments for ${selectedUser.name.split(' ')[0]}` : `Total commitments in ${monthName}`}
                        </p>
                    </div>

                    <div className="rounded-2xl border border-border bg-card p-4 shadow-2xs">
                        <div className="flex items-center justify-between">
                            <span className="text-xs font-semibold text-muted-foreground">Upcoming</span>
                            <Clock className="size-4 text-emerald-600" />
                        </div>
                        <p className="mt-2 text-2xl font-black tracking-tight text-foreground">{dynamicCounts.upcoming}</p>
                        <p className="text-[11px] text-muted-foreground">From today forward in {monthShort}</p>
                    </div>

                    <div className="rounded-2xl border border-border bg-card p-4 shadow-2xs">
                        <div className="flex items-center justify-between">
                            <span className="text-xs font-semibold text-muted-foreground">Active Filter</span>
                            <Filter className="size-4 text-purple-600" />
                        </div>
                        <p className="mt-2 text-2xl font-black tracking-tight text-foreground">
                            {filteredEvents.length} <span className="text-xs font-normal text-muted-foreground">/ {events.length}</span>
                        </p>
                        <p className="text-[11px] text-muted-foreground">
                            {selectedTypes.length === 0 ? 'Showing all categories' : `${selectedTypes.length} types selected`}
                        </p>
                    </div>
                </div>

                {/* Error Banner if fetch failed */}
                {error && (
                    <div className="flex items-center justify-between gap-3 rounded-2xl border border-destructive/30 bg-destructive/10 px-4 py-3 text-sm text-destructive">
                        <div className="flex items-center gap-2">
                            <AlertCircle className="size-4 shrink-0" />
                            <span>{error}</span>
                        </div>
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() => {
                                setError(null);
                                setFetchNonce((n) => n + 1);
                            }}
                            className="h-7 border-destructive/40 bg-background text-destructive hover:bg-destructive/15"
                        >
                            Retry
                        </Button>
                    </div>
                )}

                {/* Main Calendar Card */}
                <div className="rounded-2xl border border-border bg-card shadow-xs">
                    {/* Toolbar Header */}
                    <div className="flex flex-col gap-4 border-b border-border p-5 sm:flex-row sm:items-center sm:justify-between">
                        {/* Month navigation and Today shortcut */}
                        <div className="flex items-center gap-2">
                            <div className="flex items-center gap-1 rounded-xl border border-border bg-muted/40 p-1">
                                <button
                                    type="button"
                                    onClick={() => shiftMonth(-1)}
                                    title="Previous Month"
                                    className="grid size-7 place-items-center rounded-lg text-muted-foreground hover:bg-card hover:text-foreground transition-colors"
                                >
                                    <ChevronLeft className="size-4" />
                                </button>
                                <button
                                    type="button"
                                    onClick={() => shiftMonth(1)}
                                    title="Next Month"
                                    className="grid size-7 place-items-center rounded-lg text-muted-foreground hover:bg-card hover:text-foreground transition-colors"
                                >
                                    <ChevronRight className="size-4" />
                                </button>
                            </div>

                            <h2 className="text-lg font-black tracking-tight text-foreground sm:text-xl">
                                {monthName}
                            </h2>

                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={jumpToday}
                                className="h-8 rounded-xl px-2.5 text-xs font-semibold"
                            >
                                Today
                            </Button>
                        </div>

                        {/* People Filter, Search & View Switcher */}
                        <div className="flex flex-wrap items-center gap-2.5">
                            {viewableUsers.length > 0 && (
                                <div className="flex items-center">
                                    <Select
                                        value={selectedUserId ? String(selectedUserId) : 'me'}
                                        onValueChange={handleUserChange}
                                    >
                                        <SelectTrigger
                                            size="sm"
                                            className="h-8 w-44 sm:w-56 rounded-xl border-input bg-background text-xs font-medium"
                                        >
                                            <div className="flex items-center gap-2 truncate">
                                                <Users className="size-3.5 shrink-0 text-muted-foreground" />
                                                <span className="truncate">
                                                    {selectedUser ? selectedUser.name : 'My Calendar'}
                                                </span>
                                            </div>
                                        </SelectTrigger>
                                        <SelectContent align="end" className="w-64 max-h-80">
                                            <SelectItem value="me">
                                                <div className="flex flex-col text-left py-0.5">
                                                    <span className="font-semibold text-xs text-foreground">My Calendar</span>
                                                    <span className="text-[10px] text-muted-foreground">
                                                        {currentUser?.name ?? 'Personal View'}
                                                    </span>
                                                </div>
                                            </SelectItem>
                                            <div className="my-1 border-t border-border px-2 py-1 text-[10px] font-semibold tracking-wider text-muted-foreground uppercase">
                                                Authorized Team ({viewableUsers.length})
                                            </div>
                                            {viewableUsers.map((u) => (
                                                <SelectItem key={u.id} value={String(u.id)}>
                                                    <div className="flex flex-col text-left py-0.5">
                                                        <span className="font-medium text-xs text-foreground">{u.name}</span>
                                                        <span className="text-[10px] text-muted-foreground truncate">
                                                            {u.job_title ?? u.email}
                                                            {u.unit_name ? ` · ${u.unit_name}` : ''}
                                                        </span>
                                                    </div>
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>
                            )}

                            <div className="relative">
                                <Search className="pointer-events-none absolute top-1/2 left-3 size-3.5 -translate-y-1/2 text-muted-foreground" />
                                <input
                                    type="text"
                                    value={searchQuery}
                                    onChange={(e) => setSearchQuery(e.target.value)}
                                    placeholder="Filter schedule…"
                                    className="h-8 w-44 rounded-xl border border-input bg-background pr-3 pl-8 text-xs focus:ring-1 focus:ring-ring focus:outline-hidden sm:w-56"
                                />
                                {searchQuery && (
                                    <button
                                        type="button"
                                        onClick={() => setSearchQuery('')}
                                        className="absolute top-1/2 right-2.5 -translate-y-1/2 text-muted-foreground hover:text-foreground"
                                    >
                                        <X className="size-3" />
                                    </button>
                                )}
                            </div>

                            <div className="inline-flex rounded-xl border border-border bg-muted/40 p-1">
                                <button
                                    type="button"
                                    onClick={() => setViewMode('month')}
                                    className={cn(
                                        'inline-flex items-center gap-1.5 rounded-lg px-2.5 py-1 text-xs font-semibold transition-colors',
                                        viewMode === 'month'
                                            ? 'bg-card text-foreground shadow-2xs'
                                            : 'text-muted-foreground hover:text-foreground',
                                    )}
                                >
                                    <Grid3X3 className="size-3.5" />
                                    <span>Month</span>
                                </button>
                                <button
                                    type="button"
                                    onClick={() => setViewMode('week')}
                                    className={cn(
                                        'inline-flex items-center gap-1.5 rounded-lg px-2.5 py-1 text-xs font-semibold transition-colors',
                                        viewMode === 'week'
                                            ? 'bg-card text-foreground shadow-2xs'
                                            : 'text-muted-foreground hover:text-foreground',
                                    )}
                                >
                                    <Layers className="size-3.5" />
                                    <span>Week</span>
                                </button>
                                <button
                                    type="button"
                                    onClick={() => setViewMode('agenda')}
                                    className={cn(
                                        'inline-flex items-center gap-1.5 rounded-lg px-2.5 py-1 text-xs font-semibold transition-colors',
                                        viewMode === 'agenda'
                                            ? 'bg-card text-foreground shadow-2xs'
                                            : 'text-muted-foreground hover:text-foreground',
                                    )}
                                >
                                    <List className="size-3.5" />
                                    <span>Agenda</span>
                                </button>
                            </div>
                        </div>
                    </div>

                    {/* Filter Type Pills */}
                    <div className="flex flex-wrap items-center gap-1.5 border-b border-border bg-muted/20 px-5 py-2.5">
                        <span className="mr-1 text-xs font-bold text-muted-foreground">Filter:</span>
                        {Object.entries(typeConfig).map(([key, cfg]) => {
                            const active = selectedTypes.includes(key);
                            return (
                                <button
                                    key={key}
                                    type="button"
                                    onClick={() => toggleType(key)}
                                    className={cn(
                                        'inline-flex items-center gap-1.5 rounded-lg border px-2.5 py-1 text-xs font-medium transition-colors',
                                        active
                                            ? `${cfg.bg} ${cfg.text} ${cfg.border} font-bold shadow-2xs`
                                            : 'border-border bg-card text-muted-foreground hover:bg-muted',
                                    )}
                                >
                                    <span className={cn('size-2 rounded-full', cfg.dot)} />
                                    <span>{cfg.label}</span>
                                </button>
                            );
                        })}
                        {selectedTypes.length > 0 && (
                            <button
                                type="button"
                                onClick={() => setSelectedTypes([])}
                                className="ml-1 text-xs font-semibold text-muted-foreground hover:text-foreground hover:underline"
                            >
                                Clear filters
                            </button>
                        )}
                    </div>

                    {/* Calendar Body with Layout Grid */}
                    <div className="grid grid-cols-1 lg:grid-cols-4">
                        {/* Main Grid Section (3 Columns on Large Screens) */}
                        <div className="lg:col-span-3 lg:border-r lg:border-border">
                            {viewMode === 'month' && (
                                <div className="overflow-x-auto">
                                    <div className="min-w-[640px]">
                                        {/* Weekday headers */}
                                        <div className="grid grid-cols-7 border-b border-border bg-muted/40 text-center text-xs font-bold tracking-wider text-muted-foreground uppercase">
                                            {WEEKDAYS.map((day) => (
                                                <div key={day} className="py-2.5">
                                                    {day}
                                                </div>
                                            ))}
                                        </div>

                                        {/* Month cells */}
                                        <div className={cn('grid grid-cols-7 transition-opacity', loading && 'opacity-60')} aria-busy={loading}>
                                            {calendarDays.map((day, idx) => {
                                                const dayKey = toIso(day);
                                                const inMonth = day.getMonth() === cursor.getMonth();
                                                const isSelected = dayKey === selectedDate;
                                                const isCurrentDay = dayKey === today;
                                                const dayItems = filteredEvents.filter((e) => e.date === dayKey);

                                                return (
                                                    <button
                                                        key={dayKey}
                                                        type="button"
                                                        onClick={() => setSelectedDate(dayKey)}
                                                        className={cn(
                                                            'group relative min-h-28 text-left w-full cursor-pointer border-b border-border p-1.5 transition-colors sm:min-h-32 focus-visible:ring-2 focus-visible:ring-primary focus-visible:outline-hidden',
                                                            idx % 7 !== 0 && 'border-l',
                                                            !inMonth && 'bg-muted/15 text-muted-foreground/50',
                                                            isSelected && 'bg-primary/5 ring-1 ring-primary/40 ring-inset',
                                                            'hover:bg-muted/20',
                                                        )}
                                                    >
                                                        <div className="flex items-center justify-between pb-1">
                                                            <span
                                                                className={cn(
                                                                    'inline-grid size-6 place-items-center rounded-full text-xs font-semibold sm:size-7',
                                                                    isCurrentDay
                                                                        ? 'bg-primary font-bold text-primary-foreground'
                                                                        : isSelected
                                                                          ? 'bg-primary/20 font-bold text-primary'
                                                                          : inMonth
                                                                            ? 'text-foreground'
                                                                            : 'text-muted-foreground/50',
                                                                )}
                                                            >
                                                                {day.getDate()}
                                                            </span>
                                                            {dayItems.length > 0 && (
                                                                <span className="text-[10px] font-bold text-muted-foreground">
                                                                    {dayItems.length}
                                                                </span>
                                                            )}
                                                        </div>

                                                        <div className="space-y-1">
                                                            {dayItems.slice(0, MAX_CHIPS).map((ev) => {
                                                                const cfg = typeConfig[ev.source_type] ?? typeConfig.activity;
                                                                return (
                                                                    <div
                                                                        key={ev.id}
                                                                        onClick={(e) => {
                                                                            e.stopPropagation();
                                                                            setActiveEvent(ev);
                                                                        }}
                                                                        title={`${ev.title}${ev.start ? ` (${formatTime(ev.start)})` : ''}`}
                                                                        className={cn(
                                                                            'block w-full truncate rounded-md border px-1.5 py-0.5 text-left text-[11px] font-medium transition-all hover:scale-[1.02] hover:shadow-2xs cursor-pointer',
                                                                            cfg.bg,
                                                                            cfg.text,
                                                                            cfg.border,
                                                                        )}
                                                                    >
                                                                        <span className="font-semibold">{ev.start && !ev.all_day ? `${formatTime(ev.start)} ` : ''}</span>
                                                                        <span>{ev.title}</span>
                                                                    </div>
                                                                );
                                                            })}
                                                            {dayItems.length > MAX_CHIPS && (
                                                                <p className="px-1 text-[10px] font-bold text-muted-foreground">
                                                                    +{dayItems.length - MAX_CHIPS} more
                                                                </p>
                                                            )}
                                                        </div>
                                                    </button>
                                                );
                                            })}
                                        </div>
                                    </div>
                                </div>
                            )}

                            {viewMode === 'week' && (
                                <div className="overflow-x-auto">
                                    <div className="min-w-[640px]">
                                        <div className="grid grid-cols-7 border-b border-border bg-muted/40 text-center text-xs font-bold tracking-wider text-muted-foreground uppercase">
                                            {weekDays.map((day) => {
                                                const dayKey = toIso(day);
                                                const isCurrentDay = dayKey === today;
                                                const isSelected = dayKey === selectedDate;
                                                return (
                                                    <button
                                                        key={dayKey}
                                                        type="button"
                                                        onClick={() => setSelectedDate(dayKey)}
                                                        className={cn(
                                                            'w-full cursor-pointer py-2.5 transition-colors hover:bg-muted/60 focus-visible:ring-2 focus-visible:ring-primary focus-visible:outline-hidden',
                                                            isSelected && 'bg-primary/10 text-primary font-black',
                                                        )}
                                                    >
                                                        <div>{WEEKDAYS[day.getDay()]}</div>
                                                        <div
                                                            className={cn(
                                                                'mt-1 inline-grid size-6 place-items-center rounded-full text-xs',
                                                                isCurrentDay ? 'bg-primary text-primary-foreground font-bold' : '',
                                                            )}
                                                        >
                                                            {day.getDate()}
                                                        </div>
                                                    </button>
                                                );
                                            })}
                                        </div>

                                        <div className="grid grid-cols-7 min-h-[450px]">
                                            {weekDays.map((day, idx) => {
                                                const dayKey = toIso(day);
                                                const isSelected = dayKey === selectedDate;
                                                const dayItems = filteredEvents.filter((e) => e.date === dayKey);

                                                return (
                                                    <div
                                                        key={dayKey}
                                                        onClick={() => setSelectedDate(dayKey)}
                                                        className={cn(
                                                            'cursor-pointer border-b border-border p-2 transition-colors hover:bg-muted/10',
                                                            idx % 7 !== 0 && 'border-l',
                                                            isSelected && 'bg-primary/5',
                                                        )}
                                                    >
                                                        <div className="space-y-1.5">
                                                            {dayItems.map((ev) => {
                                                                const cfg = typeConfig[ev.source_type] ?? typeConfig.activity;
                                                                return (
                                                                    <button
                                                                        key={ev.id}
                                                                        type="button"
                                                                        onClick={(e) => {
                                                                            e.stopPropagation();
                                                                            setActiveEvent(ev);
                                                                        }}
                                                                        className={cn(
                                                                            'block w-full rounded-lg border p-1.5 text-left text-xs transition-shadow hover:shadow-xs',
                                                                            cfg.bg,
                                                                            cfg.text,
                                                                            cfg.border,
                                                                        )}
                                                                    >
                                                                        <div className="font-bold truncate">{ev.title}</div>
                                                                        <div className="text-[10px] opacity-80">
                                                                            {ev.start && !ev.all_day ? formatTime(ev.start) : 'All Day'}
                                                                        </div>
                                                                    </button>
                                                                );
                                                            })}
                                                            {dayItems.length === 0 && (
                                                                <p className="mt-8 text-center text-[11px] text-muted-foreground/60 italic">
                                                                    No events
                                                                </p>
                                                            )}
                                                        </div>
                                                    </div>
                                                );
                                            })}
                                        </div>
                                    </div>
                                </div>
                            )}

                            {viewMode === 'agenda' && (
                                <div className="divide-y divide-border p-4 sm:p-6">
                                    {agendaGroups.length === 0 ? (
                                        <div className="rounded-2xl border border-dashed border-border py-16 text-center text-muted-foreground">
                                            <CalendarDays className="mx-auto size-10 opacity-30" />
                                            <p className="mt-3 text-sm font-medium">No commitments found</p>
                                            <p className="text-xs text-muted-foreground/80">There are no scheduled items for the active filters in this time window.</p>
                                            <div className="mt-4 flex flex-wrap items-center justify-center gap-2">
                                                {selectedTypes.length > 0 && (
                                                    <Button type="button" size="xs" variant="outline" onClick={() => setSelectedTypes([])} className="rounded-lg text-xs">
                                                        Clear type filters
                                                    </Button>
                                                )}
                                                {can.createActivity && (
                                                    <Button asChild size="xs" variant="outline" className="rounded-lg text-xs">
                                                        <Link href="/crm/activities">
                                                            <Plus className="mr-1 size-3" /> Log Activity
                                                        </Link>
                                                    </Button>
                                                )}
                                                {can.createMeeting && (
                                                    <Button asChild size="xs" variant="outline" className="rounded-lg text-xs">
                                                        <Link href="/meetings/create">
                                                            <Plus className="mr-1 size-3" /> Schedule Meeting
                                                        </Link>
                                                    </Button>
                                                )}
                                            </div>
                                        </div>
                                    ) : (
                                        agendaGroups.map(([dateKey, groupEvents]) => (
                                            <div key={dateKey} className="py-4 first:pt-0 last:pb-0">
                                                <div className="mb-2.5 flex items-center gap-2">
                                                    <span className="text-xs font-black text-foreground">
                                                        {formatDateFull(dateKey)}
                                                    </span>
                                                    {dateKey === today && (
                                                        <Badge variant="outline" className="h-5 bg-primary/10 text-[10px] text-primary border-primary/20">
                                                            Today
                                                        </Badge>
                                                    )}
                                                    <span className="text-[11px] text-muted-foreground">
                                                        ({groupEvents.length} {groupEvents.length === 1 ? 'item' : 'items'})
                                                    </span>
                                                </div>

                                                <div className="space-y-2">
                                                    {groupEvents.map((ev) => {
                                                        const cfg = typeConfig[ev.source_type] ?? typeConfig.activity;
                                                        return (
                                                            <div
                                                                key={ev.id}
                                                                role="button"
                                                                tabIndex={0}
                                                                onClick={() => setActiveEvent(ev)}
                                                                onKeyDown={openEventOnKeyDown(ev)}
                                                                className="flex cursor-pointer items-center justify-between rounded-xl border border-border bg-card p-3 transition-all hover:border-primary/40 hover:shadow-xs focus-visible:ring-2 focus-visible:ring-primary focus-visible:outline-hidden"
                                                            >
                                                                <div className="flex items-center gap-3 overflow-hidden">
                                                                    <span className={cn('size-2.5 shrink-0 rounded-full', cfg.dot)} />
                                                                    <div className="truncate">
                                                                        <div className="flex items-center gap-2">
                                                                            <span className="font-bold text-foreground text-sm truncate">
                                                                                {ev.title}
                                                                            </span>
                                                                            <span
                                                                                className={cn(
                                                                                    'rounded-md px-1.5 py-0.5 text-[10px] font-bold uppercase tracking-wider',
                                                                                    cfg.bg,
                                                                                    cfg.text,
                                                                                )}
                                                                            >
                                                                                {cfg.label}
                                                                            </span>
                                                                        </div>
                                                                        <div className="mt-0.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted-foreground">
                                                                            {ev.start && (
                                                                                <span className="inline-flex items-center gap-1 font-medium">
                                                                                    <Clock className="size-3 text-muted-foreground" />
                                                                                    {ev.all_day ? 'All day' : `${formatTime(ev.start)}${ev.end ? ` - ${formatTime(ev.end)}` : ''}`}
                                                                                </span>
                                                                            )}
                                                                            {ev.meta?.related_name && (
                                                                                <span className="inline-flex items-center gap-1 truncate">
                                                                                    <Building2 className="size-3" />
                                                                                    {ev.meta.related_name}
                                                                                </span>
                                                                            )}
                                                                            {ev.meta?.project_name && (
                                                                                <span className="inline-flex items-center gap-1 truncate">
                                                                                    {ev.meta.project_name}
                                                                                </span>
                                                                            )}
                                                                        </div>
                                                                    </div>
                                                                </div>

                                                                <div className="flex items-center gap-2 shrink-0">
                                                                    <Badge variant="outline" className="text-[11px] capitalize">
                                                                        {ev.status}
                                                                    </Badge>
                                                                </div>
                                                            </div>
                                                        );
                                                    })}
                                                </div>
                                            </div>
                                        ))
                                    )}
                                </div>
                            )}
                        </div>

                        {/* Selected Day Agenda Drawer (1 Column on Large Screens) */}
                        <div className="border-t border-border p-5 lg:border-t-0 lg:p-6 bg-muted/10">
                            <div className="sticky top-6 space-y-4">
                                <div className="border-b border-border pb-3">
                                    <div className="flex items-center justify-between">
                                        <h3 className="font-black text-foreground">Day Agenda</h3>
                                        {selectedDate === today && (
                                            <Badge variant="outline" className="bg-primary/10 text-primary border-primary/20 text-[10px]">
                                                Today
                                            </Badge>
                                        )}
                                    </div>
                                    <p className="mt-0.5 text-xs text-muted-foreground">
                                        {formatDateFull(selectedDate)}
                                    </p>
                                </div>

                                <div className="space-y-2 max-h-[500px] overflow-y-auto pr-1">
                                    {selectedDayEvents.length === 0 ? (
                                        <div className="py-12 text-center text-muted-foreground">
                                            <CalendarIcon className="mx-auto size-8 opacity-30" />
                                            <p className="mt-2 text-xs font-medium">No events scheduled for this day.</p>
                                            <p className="text-[11px] text-muted-foreground/80">Select another date or add an event below.</p>
                                            <div className="mt-4 flex flex-wrap items-center justify-center gap-2">
                                                {can.createActivity && (
                                                    <Button asChild size="xs" variant="outline" className="rounded-lg text-xs">
                                                        <Link href="/crm/activities">
                                                            <Plus className="mr-1 size-3" /> Activity
                                                        </Link>
                                                    </Button>
                                                )}
                                                {can.createMeeting && (
                                                    <Button asChild size="xs" variant="outline" className="rounded-lg text-xs">
                                                        <Link href="/meetings/create">
                                                            <Plus className="mr-1 size-3" /> Meeting
                                                        </Link>
                                                    </Button>
                                                )}
                                                {can.createTask && (
                                                    <Button asChild size="xs" variant="outline" className="rounded-lg text-xs">
                                                        <Link href="/tasks/create">
                                                            <Plus className="mr-1 size-3" /> Task
                                                        </Link>
                                                    </Button>
                                                )}
                                                {can.createTicket && (
                                                    <Button asChild size="xs" variant="outline" className="rounded-lg text-xs">
                                                        <Link href={can.createTicketUrl || '/tickets/create'}>
                                                            <Plus className="mr-1 size-3" /> Ticket
                                                        </Link>
                                                    </Button>
                                                )}
                                            </div>
                                        </div>
                                    ) : (
                                        selectedDayEvents.map((ev) => {
                                            const cfg = typeConfig[ev.source_type] ?? typeConfig.activity;
                                            return (
                                                <div
                                                    key={ev.id}
                                                    role="button"
                                                    tabIndex={0}
                                                    onClick={() => setActiveEvent(ev)}
                                                    onKeyDown={openEventOnKeyDown(ev)}
                                                    className={cn(
                                                        'cursor-pointer rounded-xl border p-3 transition hover:shadow-xs focus-visible:ring-2 focus-visible:ring-primary focus-visible:outline-hidden',
                                                        cfg.bg,
                                                        cfg.border,
                                                    )}
                                                >
                                                    <div className="flex items-center justify-between gap-2">
                                                        <span
                                                            className={cn(
                                                                'rounded-md px-1.5 py-0.5 text-[10px] font-bold uppercase tracking-wider',
                                                                'bg-background/80',
                                                                cfg.text,
                                                            )}
                                                        >
                                                            {cfg.label}
                                                        </span>
                                                        <span className="text-[11px] font-bold text-muted-foreground">
                                                            {ev.all_day ? 'All day' : formatTime(ev.start)}
                                                        </span>
                                                    </div>

                                                    <h4 className="mt-1.5 font-bold text-foreground text-xs leading-snug">
                                                        {ev.title}
                                                    </h4>

                                                    {ev.meta?.related_name && (
                                                        <p className="mt-1 flex items-center gap-1 text-[11px] text-muted-foreground truncate">
                                                            <Building2 className="size-3 shrink-0" />
                                                            {ev.meta.related_name}
                                                        </p>
                                                    )}

                                                    {ev.description && (
                                                        <p className="mt-1 text-[11px] text-muted-foreground line-clamp-2">
                                                            {ev.description}
                                                        </p>
                                                    )}
                                                </div>
                                            );
                                        })
                                    )}
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                {/* Event Detail Dialog Modal */}
                <Dialog open={activeEvent !== null} onOpenChange={(open) => !open && setActiveEvent(null)}>
                    <DialogContent className="max-w-md rounded-2xl p-6">
                        {activeEvent && (
                            <>
                                <DialogHeader>
                                    <div className="flex items-center gap-2">
                                        <Badge
                                            variant="outline"
                                            className={cn(
                                                'font-bold capitalize',
                                                typeConfig[activeEvent.source_type]?.bg,
                                                typeConfig[activeEvent.source_type]?.text,
                                            )}
                                        >
                                            {activeEvent.source_type}
                                        </Badge>
                                        <Badge variant="outline" className="capitalize text-xs">
                                            {activeEvent.status}
                                        </Badge>
                                    </div>
                                    <DialogTitle className="mt-2 text-lg font-black text-foreground">
                                        {activeEvent.title}
                                    </DialogTitle>
                                    <DialogDescription className="text-xs text-muted-foreground">
                                        Scheduled details and linked record attributes.
                                    </DialogDescription>
                                </DialogHeader>

                                <div className="mt-4 space-y-4 text-xs">
                                    {/* Timing Block */}
                                    <div className="flex items-center gap-3 rounded-xl border border-border bg-muted/20 p-3">
                                        <Clock className="size-4 text-primary shrink-0" />
                                        <div>
                                            <div className="font-bold text-foreground">
                                                {formatDateFull(activeEvent.date)}
                                            </div>
                                            <div className="text-muted-foreground">
                                                {activeEvent.all_day
                                                    ? 'All Day Commitment'
                                                    : `${formatTime(activeEvent.start)}${activeEvent.end ? ` - ${formatTime(activeEvent.end)}` : ''}`}
                                            </div>
                                        </div>
                                    </div>

                                    {/* Location / Virtual Link */}
                                    {activeEvent.location && (
                                        <div className="flex items-center gap-3 rounded-xl border border-border bg-muted/20 p-3">
                                            {activeEvent.location.startsWith('http') ? (
                                                <Video className="size-4 text-sky-600 shrink-0" />
                                            ) : (
                                                <MapPin className="size-4 text-emerald-600 shrink-0" />
                                            )}
                                            <div className="overflow-hidden">
                                                <div className="font-bold text-foreground truncate">
                                                    {activeEvent.location}
                                                </div>
                                                {activeEvent.location.startsWith('http') && (
                                                    <a
                                                        href={activeEvent.location}
                                                        target="_blank"
                                                        rel="noreferrer"
                                                        className="text-primary hover:underline inline-flex items-center gap-1 mt-0.5"
                                                    >
                                                        Join Meeting <ExternalLink className="size-3" />
                                                    </a>
                                                )}
                                            </div>
                                        </div>
                                    )}

                                    {/* Related entity */}
                                    {(activeEvent.meta?.related_name || activeEvent.meta?.client || activeEvent.meta?.project_name) && (
                                        <div className="space-y-1 rounded-xl border border-border bg-card p-3">
                                            <span className="text-[11px] font-semibold text-muted-foreground uppercase tracking-wide">
                                                Related Context
                                            </span>
                                            <p className="font-bold text-foreground text-sm">
                                                {activeEvent.meta?.related_name || activeEvent.meta?.client || activeEvent.meta?.project_name}
                                            </p>
                                        </div>
                                    )}

                                    {/* Description / Agenda */}
                                    {activeEvent.description && (
                                        <div className="space-y-1">
                                            <span className="text-[11px] font-semibold text-muted-foreground uppercase tracking-wide">
                                                Description / Notes
                                            </span>
                                            <p className="rounded-xl border border-border bg-muted/20 p-3 text-muted-foreground leading-relaxed whitespace-pre-wrap">
                                                {activeEvent.description}
                                            </p>
                                        </div>
                                    )}

                                    {/* Footer Action */}
                                    {activeEvent.url && (
                                        <div className="pt-2">
                                            <Button
                                                asChild
                                                className="w-full rounded-xl"
                                                onClick={() => setActiveEvent(null)}
                                            >
                                                <Link href={activeEvent.url}>
                                                    Open Record Details <ExternalLink className="ml-1.5 size-3.5" />
                                                </Link>
                                            </Button>
                                        </div>
                                    )}
                                </div>
                            </>
                        )}
                    </DialogContent>
                </Dialog>
            </div>
        </>
    );
}

CalendarIndex.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
