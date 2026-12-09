import {
    AlertTriangle,
    Calendar,
    Check,
    CheckCircle2,
    Copy,
    Eye,
    FileText,
    Printer,
    ShieldAlert,
    X,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import { Badge } from '@/components/shadcn/badge';
import { Button } from '@/components/shadcn/button';

type WeeklySnapshotData = {
    generated_at: string;
    window: { from: string; to: string };
    project: {
        id: number;
        project_number: string;
        name: string;
        unit: string | null;
        owner: string | null;
        lead: string | null;
        status: string;
        status_label: string;
        planned_end_date: string | null;
        days_remaining: number | null;
        overdue: boolean;
        progress_percent: number | null;
        tasks_done: number;
        tasks_total: number;
    };
    completed_this_week: {
        id: number;
        task_number: string;
        title: string;
        assignee: string;
        completed_at: string | null;
    }[];
    blocked_or_overdue: {
        id: number;
        task_number: string;
        title: string;
        status: string;
        status_label: string;
        due_date: string | null;
        assignee: string;
    }[];
    high_risks: {
        id: number;
        title: string;
        score: number;
        severity: string;
        owner: string;
    }[];
    monitored_items: {
        id: number;
        escalation_number: string;
        item_type: 'project' | 'task';
        curated_title: string;
        status_label: string;
        open_questions: number;
        latest_qa: {
            question: string;
            answer: string | null;
            is_answered: boolean;
        } | null;
    }[];
};

type Props = {
    open: boolean;
    onClose: () => void;
    projectId: number;
};

function buildMarkdownSummary(data: WeeklySnapshotData): string {
    const p = data.project;
    const lines: string[] = [
        `# Weekly Project Status Snapshot — ${p.project_number}: ${p.name}`,
        `Period: ${data.window.from} to ${data.window.to} | Generated: ${data.generated_at}`,
        `Status: ${p.status_label} | Progress: ${p.progress_percent ?? 0}% (${p.tasks_done}/${p.tasks_total} tasks) | Lead: ${p.lead ?? p.owner ?? 'Unassigned'}`,
        p.planned_end_date
            ? `Planned End: ${p.planned_end_date}${p.overdue ? ' (OVERDUE)' : p.days_remaining !== null ? ` (${p.days_remaining}d remaining)` : ''}`
            : 'Planned End: Not set',
        '',
        `## Completed This Week (${data.completed_this_week.length})`,
        ...(data.completed_this_week.length > 0
            ? data.completed_this_week.map(
                  (t) => `- [${t.task_number}] ${t.title} — ${t.assignee} (${t.completed_at ?? ''})`,
              )
            : ['- None']),
        '',
        `## Blocked or Overdue Tasks (${data.blocked_or_overdue.length})`,
        ...(data.blocked_or_overdue.length > 0
            ? data.blocked_or_overdue.map(
                  (t) => `- [${t.task_number}] ${t.title} (${t.status_label}, Due: ${t.due_date ?? 'N/A'}, ${t.assignee})`,
              )
            : ['- None']),
        '',
        `## High-Severity Open Risks (${data.high_risks.length})`,
        ...(data.high_risks.length > 0
            ? data.high_risks.map((r) => `- ${r.title} (Score ${r.score} / ${r.severity}, Owner: ${r.owner})`)
            : ['- None']),
        '',
        `## Operations Monitoring Items (${data.monitored_items.length})`,
        ...(data.monitored_items.length > 0
            ? data.monitored_items.map(
                  (m) =>
                      `- ${m.escalation_number}: ${m.curated_title} (${m.status_label}${m.open_questions > 0 ? `, ${m.open_questions} open Q` : ''})`,
              )
            : ['- None']),
    ];

    return lines.join('\n');
}

export default function WeeklySnapshotModal({ open, onClose, projectId }: Props) {
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [data, setData] = useState<WeeklySnapshotData | null>(null);
    const [copied, setCopied] = useState(false);

    useEffect(() => {
        if (!open) {
            return;
        }
        let cancelled = false;
        setLoading(true);
        setError(null);

        fetch(`/projects/${projectId}/weekly-snapshot`, {
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        })
            .then((res) => {
                if (!res.ok) {
                    throw new Error('Could not load weekly project snapshot.');
                }
                return res.json() as Promise<WeeklySnapshotData>;
            })
            .then((json) => {
                if (!cancelled) {
                    setData(json);
                }
            })
            .catch((err: unknown) => {
                if (!cancelled) {
                    setError(err instanceof Error ? err.message : 'Failed to load snapshot.');
                }
            })
            .finally(() => {
                if (!cancelled) {
                    setLoading(false);
                }
            });

        return () => {
            cancelled = true;
        };
    }, [open, projectId]);

    if (!open) {
        return null;
    }

    async function copySummary() {
        if (!data) {
            return;
        }
        try {
            await navigator.clipboard.writeText(buildMarkdownSummary(data));
            setCopied(true);
            setTimeout(() => setCopied(false), 2500);
        } catch {
            setCopied(false);
        }
    }

    return (
        <div
            className="fixed inset-0 z-40 flex items-center justify-center bg-slate-950/50 p-4 backdrop-blur-[2px]"
            role="dialog"
            aria-modal="true"
            onClick={(e) => {
                if (e.target === e.currentTarget) {
                    onClose();
                }
            }}
        >
            <div className="flex max-h-[90vh] w-full max-w-3xl flex-col overflow-hidden rounded-2xl border border-border bg-card shadow-2xl">
                {/* Header */}
                <div className="flex items-start justify-between gap-3 border-b border-border/80 bg-muted/30 px-6 py-4">
                    <div className="flex items-center gap-2.5 min-w-0">
                        <FileText className="size-5 shrink-0 text-primary" />
                        <div className="min-w-0">
                            <h2 className="text-base font-semibold text-foreground">
                                Weekly Project Status Snapshot
                            </h2>
                            <p className="mt-0.5 text-xs text-muted-foreground">
                                {data
                                    ? `${data.window.from} → ${data.window.to} · Ready for weekly operations & executive review`
                                    : 'Compiling live project progress, blockers, risks, and monitoring Q&A...'}
                            </p>
                        </div>
                    </div>
                    <div className="flex items-center gap-2 shrink-0">
                        {data && (
                            <>
                                <Button type="button" variant="outline" size="sm" onClick={copySummary}>
                                    {copied ? (
                                        <>
                                            <Check className="mr-1.5 size-3.5 text-emerald-600" />
                                            Copied
                                        </>
                                    ) : (
                                        <>
                                            <Copy className="mr-1.5 size-3.5" />
                                            Copy Summary
                                        </>
                                    )}
                                </Button>
                                <Button type="button" variant="outline" size="sm" onClick={() => window.print()}>
                                    <Printer className="mr-1.5 size-3.5" />
                                    Print
                                </Button>
                            </>
                        )}
                        <button
                            type="button"
                            onClick={onClose}
                            aria-label="Close"
                            className="rounded-lg p-1.5 text-muted-foreground hover:bg-muted hover:text-foreground"
                        >
                            <X className="size-4" />
                        </button>
                    </div>
                </div>

                {/* Body */}
                <div className="flex-1 overflow-y-auto px-6 py-5 space-y-5">
                    {loading && (
                        <div className="space-y-3 py-8">
                            <div className="h-6 w-2/3 animate-pulse rounded bg-muted" />
                            <div className="h-24 w-full animate-pulse rounded-xl bg-muted" />
                            <div className="h-24 w-full animate-pulse rounded-xl bg-muted" />
                        </div>
                    )}

                    {error && (
                        <div className="rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-700">
                            {error}
                        </div>
                    )}

                    {!loading && !error && data && (
                        <>
                            {/* Executive Strip */}
                            <div className="grid gap-3 sm:grid-cols-4">
                                <div className="rounded-xl border border-border bg-muted/20 p-3.5">
                                    <div className="text-[11px] font-medium uppercase tracking-wide text-muted-foreground">
                                        Progress
                                    </div>
                                    <div className="mt-1 text-2xl font-bold text-foreground">
                                        {data.project.progress_percent ?? 0}%
                                    </div>
                                    <div className="text-xs text-muted-foreground">
                                        {data.project.tasks_done} / {data.project.tasks_total} tasks done
                                    </div>
                                </div>

                                <div className="rounded-xl border border-border bg-muted/20 p-3.5">
                                    <div className="text-[11px] font-medium uppercase tracking-wide text-muted-foreground">
                                        Status
                                    </div>
                                    <div className="mt-1.5">
                                        <Badge variant="outline" className="text-xs font-semibold">
                                            {data.project.status_label}
                                        </Badge>
                                    </div>
                                    <div className="mt-1 text-xs text-muted-foreground truncate">
                                        Lead: {data.project.lead ?? data.project.owner ?? 'Unassigned'}
                                    </div>
                                </div>

                                <div className="rounded-xl border border-border bg-muted/20 p-3.5">
                                    <div className="text-[11px] font-medium uppercase tracking-wide text-muted-foreground">
                                        Planned End
                                    </div>
                                    <div
                                        className={`mt-1 flex items-center gap-1.5 text-sm font-semibold ${
                                            data.project.overdue ? 'text-rose-600' : 'text-foreground'
                                        }`}
                                    >
                                        <Calendar className="size-3.5 shrink-0" />
                                        {data.project.planned_end_date ?? 'Not set'}
                                    </div>
                                    <div className="mt-0.5 text-xs text-muted-foreground">
                                        {data.project.overdue
                                            ? 'Overdue'
                                            : data.project.days_remaining !== null
                                              ? `${data.project.days_remaining}d remaining`
                                              : '—'}
                                    </div>
                                </div>

                                <div className="rounded-xl border border-border bg-muted/20 p-3.5">
                                    <div className="text-[11px] font-medium uppercase tracking-wide text-muted-foreground">
                                        Attention Needed
                                    </div>
                                    <div className="mt-1 text-2xl font-bold text-foreground">
                                        {data.blocked_or_overdue.length + data.high_risks.length}
                                    </div>
                                    <div className="text-xs text-muted-foreground">
                                        {data.blocked_or_overdue.length} tasks · {data.high_risks.length} high risks
                                    </div>
                                </div>
                            </div>

                            {/* Completed This Week */}
                            <section className="space-y-2">
                                <h3 className="flex items-center gap-2 text-sm font-semibold text-foreground">
                                    <CheckCircle2 className="size-4 text-emerald-600" />
                                    Completed This Week ({data.completed_this_week.length})
                                </h3>
                                {data.completed_this_week.length === 0 ? (
                                    <p className="rounded-lg border border-dashed border-border px-3.5 py-2.5 text-xs text-muted-foreground">
                                        No tasks completed in the last 7 days.
                                    </p>
                                ) : (
                                    <ul className="divide-y divide-border/70 rounded-xl border border-border bg-background">
                                        {data.completed_this_week.map((t) => (
                                            <li key={t.id} className="flex items-center justify-between gap-3 px-3.5 py-2 text-xs">
                                                <div className="min-w-0 truncate">
                                                    <span className="font-mono text-muted-foreground">{t.task_number}</span>{' '}
                                                    <span className="font-medium text-foreground">{t.title}</span>
                                                </div>
                                                <span className="shrink-0 text-muted-foreground">
                                                    {t.assignee} · {t.completed_at ?? ''}
                                                </span>
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </section>

                            {/* Blocked / Overdue Tasks */}
                            <section className="space-y-2">
                                <h3 className="flex items-center gap-2 text-sm font-semibold text-foreground">
                                    <AlertTriangle className="size-4 text-rose-600" />
                                    Blocked &amp; Overdue Tasks ({data.blocked_or_overdue.length})
                                </h3>
                                {data.blocked_or_overdue.length === 0 ? (
                                    <p className="rounded-lg border border-dashed border-border px-3.5 py-2.5 text-xs text-muted-foreground">
                                        No blocked or overdue tasks.
                                    </p>
                                ) : (
                                    <ul className="divide-y divide-border/70 rounded-xl border border-border bg-background">
                                        {data.blocked_or_overdue.map((t) => (
                                            <li key={t.id} className="flex items-center justify-between gap-3 px-3.5 py-2 text-xs">
                                                <div className="min-w-0 truncate">
                                                    <span className="font-mono text-muted-foreground">{t.task_number}</span>{' '}
                                                    <span className="font-medium text-foreground">{t.title}</span>
                                                </div>
                                                <div className="flex shrink-0 items-center gap-2">
                                                    <Badge variant="outline" className="text-[11px]">
                                                        {t.status_label}
                                                    </Badge>
                                                    <span className="text-muted-foreground">
                                                        {t.assignee}{t.due_date ? ` · Due ${t.due_date}` : ''}
                                                    </span>
                                                </div>
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </section>

                            {/* High Risks */}
                            <section className="space-y-2">
                                <h3 className="flex items-center gap-2 text-sm font-semibold text-foreground">
                                    <ShieldAlert className="size-4 text-amber-600" />
                                    High-Severity Open Risks ({data.high_risks.length})
                                </h3>
                                {data.high_risks.length === 0 ? (
                                    <p className="rounded-lg border border-dashed border-border px-3.5 py-2.5 text-xs text-muted-foreground">
                                        No high-severity open risks.
                                    </p>
                                ) : (
                                    <ul className="divide-y divide-border/70 rounded-xl border border-border bg-background">
                                        {data.high_risks.map((r) => (
                                            <li key={r.id} className="flex items-center justify-between gap-3 px-3.5 py-2 text-xs">
                                                <span className="font-medium text-foreground">{r.title}</span>
                                                <span className="shrink-0 text-muted-foreground">
                                                    Score {r.score} ({r.severity}) · {r.owner}
                                                </span>
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </section>

                            {/* Monitored Ops Items */}
                            <section className="space-y-2">
                                <h3 className="flex items-center gap-2 text-sm font-semibold text-foreground">
                                    <Eye className="size-4 text-primary" />
                                    Operations Monitoring &amp; Latest Q&amp;A ({data.monitored_items.length})
                                </h3>
                                {data.monitored_items.length === 0 ? (
                                    <p className="rounded-lg border border-dashed border-border px-3.5 py-2.5 text-xs text-muted-foreground">
                                        No active items shared with Operations Monitoring.
                                    </p>
                                ) : (
                                    <ul className="space-y-2">
                                        {data.monitored_items.map((m) => (
                                            <li key={m.id} className="rounded-xl border border-border bg-background p-3 text-xs space-y-1.5">
                                                <div className="flex flex-wrap items-center justify-between gap-2">
                                                    <span className="font-medium text-foreground">
                                                        <span className="font-mono text-muted-foreground">
                                                            {m.escalation_number}
                                                        </span>{' '}
                                                        {m.curated_title}
                                                    </span>
                                                    <Badge variant="outline" className="text-[11px]">
                                                        {m.status_label}
                                                    </Badge>
                                                </div>
                                                {m.latest_qa && (
                                                    <div className="rounded-lg bg-muted/40 px-3 py-2 text-xs text-muted-foreground">
                                                        <div>
                                                            <span className="font-semibold text-foreground">Q:</span>{' '}
                                                            {m.latest_qa.question}
                                                        </div>
                                                        {m.latest_qa.is_answered && m.latest_qa.answer ? (
                                                            <div className="mt-1">
                                                                <span className="font-semibold text-foreground">A:</span>{' '}
                                                                {m.latest_qa.answer}
                                                            </div>
                                                        ) : (
                                                            <div className="mt-1 italic">Awaiting Project Lead answer</div>
                                                        )}
                                                    </div>
                                                )}
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </section>
                        </>
                    )}
                </div>

                {/* Footer */}
                <div className="flex items-center justify-end gap-2 border-t border-border/80 bg-muted/20 px-6 py-3.5">
                    <Button type="button" variant="outline" onClick={onClose}>
                        Close
                    </Button>
                </div>
            </div>
        </div>
    );
}
