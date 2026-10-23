import { Link, usePage } from '@inertiajs/react';
import { CalendarClock, Clock } from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
import { Badge } from '@/components/access/ui';
import WeeklyPlanNav from '@/components/projects/weekly-plan-nav';
import { Card } from '@/components/shadcn/card';
import { Progress } from '@/components/shadcn/progress';
import { humanize, priorityTone } from '@/lib/projects';
import { commitmentStatusTone } from '@/lib/weekly-plans';

type Commitment = {
    id: number;
    title: string;
    status: string;
    priority: string;
    due_date: string | null;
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

function Stat({ label, value, hot = false }: { label: string; value: number; hot?: boolean }) {
    return (
        <div className="rounded-2xl border border-border bg-card px-5 py-4">
            <p className={`text-2xl font-bold tracking-tight ${hot ? 'text-brand-amber-ink' : ''}`}>{value}</p>
            <p className="mt-0.5 text-sm text-muted-foreground">{label}</p>
        </div>
    );
}

export default function WeeklyPlanMyWeek() {
    const { commitments } = usePage<PageProps>().props;
    const overdue = commitments.filter((c) => c.overdue).length;
    const ready = commitments.filter((c) => c.can_submit || (c.task_closed && !c.terminal && c.status !== 'submitted')).length;
    const open = commitments.filter((c) => !c.terminal).length;

    return (
        <AccessShell title="My week" description="Commitments assigned to you on active weekly plans.">
            <WeeklyPlanNav current="my-week" />

            <div className="grid gap-4 sm:grid-cols-3">
                <Stat label="Open commitments" value={open} />
                <Stat label="Overdue" value={overdue} hot={overdue > 0} />
                <Stat label="Ready to submit" value={ready} />
            </div>

            {commitments.length === 0 ? (
                <Card className="px-6 py-14 text-center text-sm text-muted-foreground">Nothing is assigned to you on an active plan this week.</Card>
            ) : (
                <ul className="grid gap-4 lg:grid-cols-2">
                    {commitments.map((c) => (
                        <li key={c.id}>
                            <Card className="h-full p-5 transition-colors hover:border-[#c9daf4] hover:bg-[#f8fbff]">
                                <div className="flex flex-wrap items-center gap-2">
                                    <Badge tone={commitmentStatusTone(c.status)}>{humanize(c.status)}</Badge>
                                    <Badge tone={priorityTone(c.priority)}>{humanize(c.priority)}</Badge>
                                    {c.overdue && <Badge tone="red">overdue</Badge>}
                                    {c.task_closed && !c.terminal && c.status !== 'submitted' && <Badge tone="green">task closed, ready to submit</Badge>}
                                </div>

                                <Link href={`/weekly-plans/${c.plan.id}`} className="mt-3 block text-base font-semibold hover:text-primary">
                                    {c.title}
                                </Link>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    <span className="font-mono text-xs">{c.plan.plan_number}</span>
                                    {c.plan.scope ? ` · ${c.plan.scope}` : ''}
                                </p>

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
                    ))}
                </ul>
            )}
        </AccessShell>
    );
}
