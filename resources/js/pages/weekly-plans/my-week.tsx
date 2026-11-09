import { useState, useMemo } from 'react';
import { Link, usePage } from '@inertiajs/react';
import { CalendarClock, Clock, CheckCircle2, Target } from 'lucide-react';
import AccessShell from '../../components/access/access-shell';
import { Badge } from '../../components/access/ui';
import WeeklyPlanNav from '../../components/projects/weekly-plan-nav';
import { Card } from '../../components/shadcn/card';
import { Progress } from '../../components/shadcn/progress';
import { humanize, priorityTone } from '../../lib/projects';
import { commitmentStatusTone } from '../../lib/weekly-plans';

type Commitment = {
    id: number;
    title: string;
    status: string;
    priority: string;
    due_date: string | null;
    expected_output?: string | null;
    actual_output?: string | null;
    overdue: boolean;
    progress_percent: number | null;
    estimated_hours: string | number | null;
    requires_evidence: boolean;
    terminal: boolean;
    task_closed: boolean;
    plan: {
        id: number;
        plan_number: string | null;
        title: string | null;
        period_start: string | null;
        period_end: string | null;
        scope: string | null;
    };
    can_submit: boolean;
};

type PageProps = { commitments: Commitment[] };

const DAYS_CONFIG = [
    { key: 'all', label: 'All Days' },
    { key: '1', label: 'Monday', short: 'Mon', dayIndex: 1 },
    { key: '2', label: 'Tuesday', short: 'Tue', dayIndex: 2 },
    { key: '3', label: 'Wednesday', short: 'Wed', dayIndex: 3 },
    { key: '4', label: 'Thursday', short: 'Thu', dayIndex: 4 },
    { key: '5', label: 'Friday', short: 'Fri', dayIndex: 5 },
    { key: '6', label: 'Saturday', short: 'Sat', dayIndex: 6 },
    { key: 'other', label: 'Other', short: 'Other', dayIndex: -1 },
] as const;

function Stat({ label, value, hot = false }: { label: string; value: number; hot?: boolean }) {
    return (
        <div className="rounded-2xl border border-border bg-card px-5 py-4">
            <p className={`text-2xl font-bold tracking-tight ${hot ? 'text-brand-amber-ink' : ''}`}>{value}</p>
            <p className="mt-0.5 text-sm text-muted-foreground">{label}</p>
        </div>
    );
}

function getCommitmentDayKey(dueDate: string | null): string {
    if (!dueDate) return 'other';
    const date = new Date(dueDate + 'T00:00:00');
    if (isNaN(date.getTime())) return 'other';
    const day = date.getDay();
    if (day >= 1 && day <= 6) {
        return String(day);
    }
    return 'other';
}

export default function WeeklyPlanMyWeek() {
    const { commitments } = usePage<PageProps>().props;
    const [selectedDay, setSelectedDay] = useState<string>('all');

    const overdue = commitments.filter((c) => c.overdue).length;
    const ready = commitments.filter((c) => c.can_submit || (c.task_closed && !c.terminal && c.status !== 'submitted')).length;
    const open = commitments.filter((c) => !c.terminal).length;

    const grouped = useMemo(() => {
        const map: Record<string, Commitment[]> = {
            '1': [],
            '2': [],
            '3': [],
            '4': [],
            '5': [],
            '6': [],
            other: [],
        };
        for (const c of commitments) {
            const key = getCommitmentDayKey(c.due_date);
            if (!map[key]) {
                map[key] = [];
            }
            map[key].push(c);
        }
        return map;
    }, [commitments]);

    const activeDays = DAYS_CONFIG.filter((d) => d.key !== 'all');

    return (
        <AccessShell title="My week" description="Commitments assigned to you on active weekly plans.">
            <WeeklyPlanNav current="my-week" />

            <div className="grid gap-4 sm:grid-cols-3">
                <Stat label="Open commitments" value={open} />
                <Stat label="Overdue" value={overdue} hot={overdue > 0} />
                <Stat label="Ready to submit" value={ready} />
            </div>

            {/* Day Selector Pills */}
            <div className="flex flex-wrap items-center gap-1.5 border-b border-border pb-3">
                <button
                    type="button"
                    onClick={() => setSelectedDay('all')}
                    className={`rounded-lg px-3 py-1.5 text-xs font-semibold transition-colors ${selectedDay === 'all'
                            ? 'bg-primary text-primary-foreground'
                            : 'bg-card text-muted-foreground hover:bg-muted hover:text-foreground'
                        }`}
                >
                    All Week ({commitments.length})
                </button>
                {activeDays.map((day) => {
                    const count = grouped[day.key]?.length || 0;
                    if (day.key === 'other' && count === 0) return null;
                    return (
                        <button
                            key={day.key}
                            type="button"
                            onClick={() => setSelectedDay(day.key)}
                            className={`inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-semibold transition-colors ${selectedDay === day.key
                                    ? 'bg-primary text-primary-foreground'
                                    : 'bg-card text-muted-foreground hover:bg-muted hover:text-foreground'
                                }`}
                        >
                            <span>{day.label}</span>
                            <span
                                className={`rounded-full px-1.5 py-0.2 text-[10px] ${selectedDay === day.key
                                        ? 'bg-primary-foreground/20 text-primary-foreground'
                                        : 'bg-muted text-muted-foreground'
                                    }`}
                            >
                                {count}
                            </span>
                        </button>
                    );
                })}
            </div>

            {commitments.length === 0 ? (
                <Card className="px-6 py-14 text-center text-sm text-muted-foreground">
                    Nothing is assigned to you on an active plan this week.
                </Card>
            ) : selectedDay === 'all' ? (
                <div className="space-y-6">
                    {activeDays.map((day) => {
                        const dayCommitments = grouped[day.key] || [];
                        if (dayCommitments.length === 0 && day.key === 'other') return null;
                        return (
                            <section key={day.key} className="space-y-3">
                                <div className="flex items-center justify-between border-b border-border pb-1.5">
                                    <h3 className="text-sm font-bold tracking-tight text-foreground flex items-center gap-2">
                                        <span>{day.label}</span>
                                        <span className="text-xs font-normal text-muted-foreground">
                                            ({dayCommitments.length} {dayCommitments.length === 1 ? 'item' : 'items'})
                                        </span>
                                    </h3>
                                </div>
                                {dayCommitments.length === 0 ? (
                                    <p className="text-xs text-muted-foreground italic py-2">No commitments scheduled for {day.label}.</p>
                                ) : (
                                    <ul className="grid gap-4 lg:grid-cols-2">
                                        {dayCommitments.map((c) => (
                                            <CommitmentCard key={c.id} c={c} />
                                        ))}
                                    </ul>
                                )}
                            </section>
                        );
                    })}
                </div>
            ) : (
                <div>
                    {(grouped[selectedDay] || []).length === 0 ? (
                        <Card className="px-6 py-10 text-center text-sm text-muted-foreground">
                            No commitments scheduled for this day.
                        </Card>
                    ) : (
                        <ul className="grid gap-4 lg:grid-cols-2">
                            {(grouped[selectedDay] || []).map((c) => (
                                <CommitmentCard key={c.id} c={c} />
                            ))}
                        </ul>
                    )}
                </div>
            )}
        </AccessShell>
    );
}

function CommitmentCard({ c }: { c: Commitment }) {
    return (
        <li>
            <Card className="h-full p-5 transition-colors hover:border-[#c9daf4] hover:bg-[#f8fbff]">
                <div className="flex flex-wrap items-center gap-2">
                    <Badge tone={commitmentStatusTone(c.status)}>{humanize(c.status)}</Badge>
                    <Badge tone={priorityTone(c.priority)}>{humanize(c.priority)}</Badge>
                    {c.overdue && <Badge tone="red">overdue</Badge>}
                    {c.task_closed && !c.terminal && c.status !== 'submitted' && (
                        <Badge tone="green">task closed, ready to submit</Badge>
                    )}
                </div>

                <Link href={`/weekly-plans/${c.plan.id}`} className="mt-3 block text-base font-semibold hover:text-primary">
                    {c.title}
                </Link>
                <p className="mt-1 text-sm text-muted-foreground">
                    <span className="font-mono text-xs">{c.plan.plan_number}</span>
                    {c.plan.scope ? ` · ${c.plan.scope}` : ''}
                </p>

                {c.expected_output && (
                    <div className="mt-3 flex items-start gap-1.5 text-xs text-foreground bg-muted/50 p-2 rounded-md">
                        <Target className="size-3.5 text-primary shrink-0 mt-0.5" />
                        <div>
                            <span className="font-semibold text-muted-foreground">Expected deliverable:</span> {c.expected_output}
                        </div>
                    </div>
                )}

                {c.actual_output && (
                    <div className="mt-1.5 flex items-start gap-1.5 text-xs text-emerald-900 bg-emerald-50 dark:bg-emerald-950/30 p-2 rounded-md">
                        <CheckCircle2 className="size-3.5 text-emerald-600 shrink-0 mt-0.5" />
                        <div>
                            <span className="font-semibold text-emerald-700">Actual deliverable:</span> {c.actual_output}
                        </div>
                    </div>
                )}

                {c.progress_percent !== null && (
                    <div className="mt-4 flex items-center gap-3">
                        <Progress value={c.progress_percent} aria-label={`${c.title} progress`} />
                        <span className="text-xs font-semibold text-muted-foreground">{c.progress_percent}%</span>
                    </div>
                )}

                <div className="mt-4 flex flex-wrap items-center gap-x-5 gap-y-1 text-xs text-muted-foreground">
                    {c.due_date && (
                        <span className="inline-flex items-center gap-1.5">
                            <CalendarClock className="size-3.5" aria-hidden /> Due {c.due_date}
                        </span>
                    )}
                    {c.estimated_hours !== null && (
                        <span className="inline-flex items-center gap-1.5">
                            <Clock className="size-3.5" aria-hidden /> {c.estimated_hours}h
                        </span>
                    )}
                    {c.requires_evidence && <span>Evidence required</span>}
                </div>
            </Card>
        </li>
    );
}
