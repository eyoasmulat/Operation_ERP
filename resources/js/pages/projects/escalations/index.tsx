import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    Activity,
    Calendar,
    CheckCircle2,
    Clock,
    Download,
    Eye,
    FileSpreadsheet,
    HelpCircle,
    MessageSquare,
    X,
} from 'lucide-react';
import { useMemo, useState, type FormEvent, type ReactNode } from 'react';
import FlashMessage from '@/components/common/flash-message';
import PageHeader from '@/components/common/page-header';
import YajraTable, { type YajraColumn } from '@/components/common/yajra-table';
import { Button } from '@/components/shadcn/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/shadcn/select';
import { Textarea } from '@/components/shadcn/textarea';
import FormField from '@/components/ui/form-field';
import AppLayout from '@/layouts/app-layout';

type Props = {
    counts: {
        submitted: number;
        acknowledged: number;
        returned: number;
        resolved: number;
    };
    projects: Array<{ id: number; label: string }>;
    units: Array<{ id: number; name: string }>;
    filters: {
        status: string;
        item_type: string;
        unit_id: string;
        project_id: string;
        date_from: string;
        date_to: string;
    };
    statuses: Record<string, string>;
    can: { review: boolean };
};

const monitoringColumns: YajraColumn[] = [
    { data: 'team', title: 'Team / Dept', orderable: false, searchable: false },
    { data: 'item', title: 'Project / Task' },
    { data: 'worker', title: 'Working On It', orderable: false, searchable: false },
    { data: 'live_status', title: 'Live Status', orderable: false, searchable: false },
    { data: 'status', title: 'Monitoring', searchable: false },
    { data: 'actions', title: '', orderable: false, searchable: false, className: 'text-right' },
];

export default function OperationsMonitoringBoard({
    counts,
    projects,
    units,
    filters,
    statuses,
    can,
}: Props) {
    const [status, setStatus] = useState(filters.status || 'all');
    const [itemType, setItemType] = useState(filters.item_type || 'all');
    const [unitId, setUnitId] = useState(filters.unit_id || 'all');
    const [projectId, setProjectId] = useState(filters.project_id || 'all');
    const [dateFrom, setDateFrom] = useState(filters.date_from ?? '');
    const [dateTo, setDateTo] = useState(filters.date_to ?? '');
    const [dateDraftFrom, setDateDraftFrom] = useState(filters.date_from ?? '');
    const [dateDraftTo, setDateDraftTo] = useState(filters.date_to ?? '');
    const [dateError, setDateError] = useState<string | null>(null);
    const [reloadKey, setReloadKey] = useState(0);

    const [askTarget, setAskTarget] = useState<{ id: number; title: string; type: string } | null>(null);
    const askForm = useForm({ question: '' });

    const tableParams = useMemo(
        () => ({
            status: status === 'all' ? '' : status,
            item_type: itemType === 'all' ? '' : itemType,
            unit_id: unitId === 'all' ? '' : unitId,
            project_id: projectId === 'all' ? '' : projectId,
            date_from: dateFrom,
            date_to: dateTo,
        }),
        [status, itemType, unitId, projectId, dateFrom, dateTo],
    );

    function syncCountsForDates(nextFrom: string, nextTo: string, resetWeek = false) {
        setDateError(null);
        const query: Record<string, string> = {};
        if (status !== 'all') {
            query.status = status;
        }
        if (itemType !== 'all') {
            query.item_type = itemType;
        }
        if (unitId !== 'all') {
            query.unit_id = unitId;
        }
        if (projectId !== 'all') {
            query.project_id = projectId;
        }
        if (!resetWeek) {
            query.date_from = nextFrom;
            query.date_to = nextTo;
        }

        router.get('/projects/escalations', query, {
            only: ['counts', 'filters'],
            preserveState: true,
            preserveScroll: true,
            replace: true,
            onSuccess: (page) => {
                const nextFilters = (page.props as unknown as Props).filters;
                setDateFrom(nextFilters.date_from ?? '');
                setDateTo(nextFilters.date_to ?? '');
                setDateDraftFrom(nextFilters.date_from ?? '');
                setDateDraftTo(nextFilters.date_to ?? '');
            },
        });
    }

    function applyDateFilter() {
        if (dateDraftFrom && dateDraftTo && dateDraftFrom > dateDraftTo) {
            setDateError('The start date must be on or before the end date.');
            return;
        }
        setDateFrom(dateDraftFrom);
        setDateTo(dateDraftTo);
        syncCountsForDates(dateDraftFrom, dateDraftTo);
    }

    function clearDateFilter() {
        setDateDraftFrom('');
        setDateDraftTo('');
        setDateFrom('');
        setDateTo('');
        syncCountsForDates('', '');
    }

    function resetToCurrentWeek() {
        syncCountsForDates('', '', true);
    }

    function handleTableAction(action: string, data: DOMStringMap) {
        const id = Number(data.id || 0);
        if (!id) {
            return;
        }

        if (action === 'ask-question') {
            askForm.clearErrors();
            askForm.setData('question', '');
            setAskTarget({
                id,
                title: data.title || 'Selected Item',
                type: data.type || 'task',
            });
            return;
        }

        if (action === 'toggle-pin') {
            router.post(
                `/projects/escalations/${id}/pin`,
                {},
                {
                    preserveScroll: true,
                    onSuccess: () => setReloadKey((k) => k + 1),
                },
            );
            return;
        }

        if (action === 'mark-noted') {
            router.post(
                `/projects/escalations/${id}/review`,
                { decision: 'acknowledged' },
                {
                    preserveScroll: true,
                    onSuccess: () => setReloadKey((k) => k + 1),
                },
            );
            return;
        }

        if (action === 'mark-closed') {
            router.post(
                `/projects/escalations/${id}/review`,
                { decision: 'resolved' },
                {
                    preserveScroll: true,
                    onSuccess: () => setReloadKey((k) => k + 1),
                },
            );
        }
    }

    function submitQuestion(e: FormEvent) {
        e.preventDefault();
        if (!askTarget) {
            return;
        }
        askForm.post(`/projects/escalations/${askTarget.id}/questions`, {
            preserveScroll: true,
            onSuccess: () => {
                setAskTarget(null);
                setReloadKey((k) => k + 1);
            },
        });
    }

    const statusCards = [
        { key: 'submitted', label: 'Waiting', count: counts.submitted, icon: Clock, tone: 'text-amber-500' },
        { key: 'acknowledged', label: 'Monitoring', count: counts.acknowledged, icon: Eye, tone: 'text-blue-500' },
        { key: 'returned', label: 'Info Requested', count: counts.returned, icon: HelpCircle, tone: 'text-rose-500' },
        { key: 'resolved', label: 'Closed', count: counts.resolved, icon: CheckCircle2, tone: 'text-emerald-500' },
    ];

    const hasActiveFilters = status !== 'all' || itemType !== 'all' || unitId !== 'all' || projectId !== 'all';

    const exportQueryString = (format: 'csv' | 'xlsx') => {
        const qs = new URLSearchParams({
            format,
            ...(tableParams.status ? { status: tableParams.status } : {}),
            ...(tableParams.item_type ? { item_type: tableParams.item_type } : {}),
            ...(tableParams.unit_id ? { unit_id: tableParams.unit_id } : {}),
            ...(tableParams.project_id ? { project_id: tableParams.project_id } : {}),
            date_from: tableParams.date_from,
            date_to: tableParams.date_to,
        });
        return `/projects/escalations/export?${qs.toString()}`;
    };

    return (
        <>
            <Head title="Operations Monitoring" />

            <div className="space-y-4">
                <PageHeader
                    title="Operations Monitoring"
                    description={
                        can.review
                            ? 'Live DataTable of projects and tasks shared by Project Leads across teams. Inspect live status, pin priority items, ask questions, or export.'
                            : 'Projects and tasks you have shared with Operations Monitoring.'
                    }
                    actions={
                        <div className="flex flex-wrap items-center gap-2">
                            {can.review && (
                                <Button asChild variant="outline" size="sm">
                                    <Link href="/operations/command">
                                        <Activity className="mr-1.5 size-3.5" />
                                        Command Radar
                                    </Link>
                                </Button>
                            )}
                            <Button asChild variant="outline" size="sm">
                                <a href={exportQueryString('csv')}>
                                    <Download className="mr-1.5 size-3.5" />
                                    CSV
                                </a>
                            </Button>
                            <Button asChild variant="outline" size="sm">
                                <a href={exportQueryString('xlsx')}>
                                    <FileSpreadsheet className="mr-1.5 size-3.5" />
                                    Excel
                                </a>
                            </Button>
                            <Button asChild variant="outline" size="sm">
                                <Link href="/projects">All Projects</Link>
                            </Button>
                        </div>
                    }
                />

                <FlashMessage />

                {dateError && (
                    <p role="alert" className="rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-700">
                        {dateError}
                    </p>
                )}

                {/* Clickable Status Summary Cards */}
                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    {statusCards.map((card) => {
                        const Icon = card.icon;
                        const active = status === card.key;
                        return (
                            <button
                                key={card.key}
                                type="button"
                                onClick={() => setStatus(active ? 'all' : card.key)}
                                className={`flex items-center justify-between rounded-xl border px-4 py-3 text-left transition ${
                                    active
                                        ? 'border-primary bg-primary/5 ring-1 ring-primary/30'
                                        : 'border-border bg-card hover:border-primary/40 hover:bg-muted/30'
                                }`}
                            >
                                <div>
                                    <div className="text-xs font-medium text-muted-foreground">
                                        {card.label}
                                    </div>
                                    <div className="mt-0.5 text-xl font-bold tabular-nums text-foreground">
                                        {card.count}
                                    </div>
                                </div>
                                <div className={`rounded-lg bg-muted/60 p-2 ${card.tone}`}>
                                    <Icon className="size-4" />
                                </div>
                            </button>
                        );
                    })}
                </div>

                {/* Server-Side Yajra DataTable */}
                <YajraTable
                    ajaxUrl="/projects/escalations/data"
                    columns={monitoringColumns}
                    order={null}
                    params={tableParams}
                    reloadKey={reloadKey}
                    itemsLabel="monitored items"
                    emptyMessage="No monitored projects or tasks match the selected filters."
                    searchPlaceholder="Search title, task, assignee, or team..."
                    onAction={handleTableAction}
                    toolbar={
                        <div className="flex flex-wrap items-center gap-2">
                            <div className="w-44">
                                <Select value={unitId} onValueChange={setUnitId}>
                                    <SelectTrigger className="h-9 w-full overflow-hidden text-left text-xs [&>span]:truncate">
                                        <SelectValue placeholder="All Teams" />
                                    </SelectTrigger>
                                    <SelectContent align="end" className="max-w-72">
                                        <SelectItem value="all">All Teams / Depts</SelectItem>
                                        {units.map((u) => (
                                            <SelectItem key={u.id} value={String(u.id)}>
                                                <span className="block truncate">{u.name}</span>
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>

                            <div className="w-36">
                                <Select value={itemType} onValueChange={setItemType}>
                                    <SelectTrigger className="h-9 text-xs">
                                        <SelectValue placeholder="All Types" />
                                    </SelectTrigger>
                                    <SelectContent align="end">
                                        <SelectItem value="all">Projects & Tasks</SelectItem>
                                        <SelectItem value="project">Projects Only</SelectItem>
                                        <SelectItem value="task">Tasks Only</SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>

                            <div className="w-36">
                                <Select value={status} onValueChange={setStatus}>
                                    <SelectTrigger className="h-9 text-xs">
                                        <SelectValue placeholder="All Statuses" />
                                    </SelectTrigger>
                                    <SelectContent align="end">
                                        <SelectItem value="all">All Statuses</SelectItem>
                                        {Object.entries(statuses).map(([key, label]) => (
                                            <SelectItem key={key} value={key}>
                                                {label}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>

                            {projects.length > 0 && (
                                <div className="w-48">
                                    <Select value={projectId} onValueChange={setProjectId}>
                                        <SelectTrigger className="h-9 w-full overflow-hidden text-left text-xs [&>span]:truncate">
                                            <SelectValue placeholder="All Projects" />
                                        </SelectTrigger>
                                        <SelectContent align="end" className="max-w-80">
                                            <SelectItem value="all">All Projects</SelectItem>
                                            {projects.map((p) => (
                                                <SelectItem key={p.id} value={String(p.id)}>
                                                    <span className="block max-w-68 truncate" title={p.label}>
                                                        {p.label}
                                                    </span>
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>
                            )}

                            <div className="flex flex-wrap items-center gap-1.5 rounded-lg border border-border bg-background px-2 py-1">
                                <Calendar className="size-3.5 text-muted-foreground" aria-hidden />
                                <input
                                    type="date"
                                    aria-label="Date from"
                                    value={dateDraftFrom}
                                    onChange={(e) => setDateDraftFrom(e.target.value)}
                                    className="h-7 rounded border border-border bg-background px-2 text-xs text-foreground"
                                />
                                <span className="text-xs text-muted-foreground">to</span>
                                <input
                                    type="date"
                                    aria-label="Date to"
                                    value={dateDraftTo}
                                    onChange={(e) => setDateDraftTo(e.target.value)}
                                    className="h-7 rounded border border-border bg-background px-2 text-xs text-foreground"
                                />
                                <Button type="button" variant="outline" size="sm" className="h-7 px-2 text-xs" onClick={applyDateFilter}>
                                    Apply
                                </Button>
                                <Button type="button" variant="ghost" size="sm" className="h-7 px-2 text-xs" onClick={resetToCurrentWeek}>
                                    This week
                                </Button>
                                {(dateDraftFrom || dateDraftTo) && (
                                    <Button type="button" variant="ghost" size="sm" className="h-7 px-2 text-xs" onClick={clearDateFilter}>
                                        Clear
                                    </Button>
                                )}
                            </div>

                            {hasActiveFilters && (
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={() => {
                                        setStatus('all');
                                        setItemType('all');
                                        setUnitId('all');
                                        setProjectId('all');
                                    }}
                                >
                                    Reset
                                </Button>
                            )}
                        </div>
                    }
                />
            </div>

            {/* Custom Ask Question Modal */}
            {askTarget && (
                <div
                    className="fixed inset-0 z-40 flex items-center justify-center bg-slate-950/50 p-4 backdrop-blur-[2px]"
                    role="dialog"
                    aria-modal="true"
                    onClick={(e) => {
                        if (e.target === e.currentTarget && !askForm.processing) {
                            setAskTarget(null);
                        }
                    }}
                >
                    <div className="w-full max-w-lg overflow-hidden rounded-2xl border border-border bg-card shadow-2xl">
                        <div className="flex items-start justify-between gap-3 border-b border-border/80 bg-muted/30 px-6 py-4">
                            <div className="flex items-start gap-3 min-w-0">
                                <div className="flex size-9 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary">
                                    <MessageSquare className="size-4" />
                                </div>
                                <div className="min-w-0">
                                    <h2 className="text-base font-semibold text-foreground">
                                        Ask Project Lead a Question
                                    </h2>
                                    <p className="mt-0.5 text-xs text-muted-foreground break-words">
                                        {askTarget.type === 'project' ? 'Project' : 'Task'}:{' '}
                                        <strong className="text-foreground">{askTarget.title}</strong>
                                    </p>
                                </div>
                            </div>
                            <button
                                type="button"
                                onClick={() => setAskTarget(null)}
                                aria-label="Close"
                                className="rounded-lg p-1.5 text-muted-foreground hover:bg-muted hover:text-foreground"
                            >
                                <X className="size-4" />
                            </button>
                        </div>

                        <form onSubmit={submitQuestion} className="space-y-4 px-6 py-5">
                            <FormField
                                label="Your question"
                                htmlFor="modal_ask_question"
                                required
                                hint="The Project Lead will be notified immediately and their answer will be permanently recorded."
                                error={askForm.errors.question}
                            >
                                <Textarea
                                    id="modal_ask_question"
                                    rows={3}
                                    value={askForm.data.question}
                                    onChange={(e) => askForm.setData('question', e.target.value)}
                                    placeholder="e.g., What is the latest ETA from the vendor, or does the team need support?"
                                    required
                                />
                            </FormField>

                            <div className="flex justify-end gap-2 border-t border-border/80 pt-4">
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setAskTarget(null)}
                                    disabled={askForm.processing}
                                >
                                    Cancel
                                </Button>
                                <Button type="submit" disabled={askForm.processing}>
                                    {askForm.processing ? 'Sending...' : 'Send Question'}
                                </Button>
                            </div>
                        </form>
                    </div>
                </div>
            )}
        </>
    );
}

OperationsMonitoringBoard.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
