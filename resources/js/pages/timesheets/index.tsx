import { Link, router, usePage } from '@inertiajs/react';
import AccessShell from '../../components/access/access-shell';
import { Badge, Card, primaryButton, linkButton } from '../../components/access/ui';
import { IconEye } from '../../components/ui/icons';
import { Button } from '../../components/shadcn/button';
import { Clock, CheckCircle2, AlertCircle, Calendar, ArrowRight, UserCheck, Eye, Filter, X } from 'lucide-react';


type TimesheetRow = {
    id: number;
    week_start_date: string;
    week_end_date: string;
    total_hours: number;
    project_hours?: number | null;
    status: 'draft' | 'submitted' | 'approved' | 'rejected';
    submitted_at: string | null;
    decided_at: string | null;
    decider?: { id: number; name: string } | null;
    user?: { id: number; name: string } | null;
    organizational_unit?: { id: number; name: string } | null;
};

type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
};

type TimesheetIndexProps = {
    my_timesheets: Paginated<TimesheetRow>;
    pending_approval: Paginated<TimesheetRow> | null;
    can_approve: boolean;
    filters?: { project: number | null };
    projects?: { id: number; label: string }[];
};

function statusBadge(status: string) {
    switch (status) {
        case 'approved':
            return <Badge tone="teal">Approved</Badge>;
        case 'submitted':
            return <Badge tone="amber">Pending Approval</Badge>;
        case 'rejected':
            return <Badge tone="red">Rejected</Badge>;
        default:
            return <Badge tone="slate">Draft</Badge>;
    }
}

export default function TimesheetIndex() {
    const { my_timesheets, pending_approval, can_approve, filters, projects } = usePage<TimesheetIndexProps>().props;
    const selectedProjectId = filters?.project ? String(filters.project) : '';

    return (
        <AccessShell title="Timesheets">
            <div className="space-y-6">
                <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight text-slate-900">Weekly Timesheets</h1>
                        <p className="mt-1 text-sm text-slate-500">
                            Track and log your working hours across tasks and projects.
                        </p>
                    </div>
                    <div className="flex items-center gap-3">
                        <Link href="/timesheets/current" className={primaryButton}>
                            <Clock className="size-4 mr-1.5" />
                            Log Time This Week
                        </Link>
                    </div>
                </div>

                {/* Project Filter Toolbar */}
                {projects && projects.length > 0 && (
                    <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white p-3 shadow-2xs">
                        <div className="flex flex-wrap items-center gap-2">
                            <span className="flex items-center gap-1.5 text-xs font-semibold text-slate-500">
                                <Filter className="size-3.5" />
                                Filter by Project:
                            </span>
                            <div className="relative min-w-64">
                                <select
                                    value={selectedProjectId}
                                    onChange={(e) => {
                                        const p = e.target.value;
                                        router.get(
                                            '/timesheets',
                                            p ? { project: p } : {},
                                            { preserveState: true, preserveScroll: true }
                                        );
                                    }}
                                    className="h-9 w-full rounded-lg border border-slate-200 bg-slate-50 pl-3 pr-8 text-xs font-medium text-slate-700 outline-none hover:bg-white focus:border-brand-teal focus:ring-2 focus:ring-brand-teal/20"
                                >
                                    <option value="">All Projects</option>
                                    {projects.map((p) => (
                                        <option key={p.id} value={p.id}>
                                            {p.label}
                                        </option>
                                    ))}
                                </select>
                            </div>
                            {selectedProjectId && (
                                <Link
                                    href="/timesheets"
                                    preserveScroll
                                    className="inline-flex h-9 items-center gap-1 rounded-lg border border-slate-200 bg-white px-2.5 text-xs font-medium text-slate-600 hover:bg-slate-50 hover:text-slate-900"
                                >
                                    <X className="size-3.5" />
                                    Clear Filter
                                </Link>
                            )}
                        </div>
                        {selectedProjectId && (
                            <div className="text-xs text-slate-500">
                                Showing timesheets containing entries for selected project
                            </div>
                        )}
                    </div>
                )}

                {can_approve && pending_approval && pending_approval.data.length > 0 && (
                    <Card
                        title="Timesheets Awaiting Your Approval"
                        description="Submitted timesheets from team members requiring review."
                    >
                        <div className="overflow-x-auto">
                            <table className="w-full text-left text-sm text-slate-700">
                                <thead className="border-b border-slate-200 bg-slate-50 text-xs font-semibold uppercase text-slate-500">
                                    <tr>
                                        <th className="px-4 py-3">Employee</th>
                                        <th className="px-4 py-3">Week Period</th>
                                        <th className="px-4 py-3">Department</th>
                                        <th className="px-4 py-3 text-right">Hours</th>
                                        <th className="px-4 py-3">Submitted</th>
                                        <th className="px-4 py-3 text-right">Action</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100">
                                    {pending_approval.data.map((ts) => (
                                        <tr key={ts.id} className="hover:bg-amber-50/40">
                                            <td className="px-4 py-3 font-medium text-slate-900">
                                                {ts.user?.name ?? 'Unknown'}
                                            </td>
                                            <td className="px-4 py-3 font-mono text-xs">
                                                {ts.week_start_date} – {ts.week_end_date}
                                            </td>
                                            <td className="px-4 py-3 text-xs text-slate-500">
                                                {ts.organizational_unit?.name ?? '—'}
                                            </td>
                                            <td className="px-4 py-3 text-right font-semibold text-slate-900">
                                                {ts.project_hours !== undefined && ts.project_hours !== null && selectedProjectId ? (
                                                    <>
                                                        <span>{Number(ts.project_hours).toFixed(2)} h</span>
                                                        <span className="block text-[11px] font-normal text-slate-400">
                                                            ({Number(ts.total_hours).toFixed(2)} h total)
                                                        </span>
                                                    </>
                                                ) : (
                                                    `${Number(ts.total_hours).toFixed(2)} h`
                                                )}
                                            </td>
                                            <td className="px-4 py-3 text-xs text-slate-500">
                                                {ts.submitted_at ? new Date(ts.submitted_at).toLocaleDateString() : '—'}
                                            </td>
                                            <td className="px-4 py-3 text-right">
                                                <Link
                                                    href={`/timesheets/${ts.id}`}
                                                    className="inline-flex items-center gap-1 text-sm font-semibold text-brand-teal hover:underline"
                                                >
                                                    Review <ArrowRight className="size-3.5" />
                                                </Link>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </Card>
                )}

                <Card title="My Timesheets" description="Your weekly work hour logs and approval history.">
                    {my_timesheets.data.length === 0 ? (
                        <div className="py-8 text-center text-sm text-slate-500">
                            {selectedProjectId ? (
                                <>
                                    No timesheets found for this project.{' '}
                                    <Link href="/timesheets" className="text-brand-teal font-semibold hover:underline">
                                        View all timesheets
                                    </Link>
                                </>
                            ) : (
                                <>
                                    No timesheets logged yet.{' '}
                                    <Link href="/timesheets/current" className="text-brand-teal font-semibold hover:underline">
                                        Start logging your hours
                                    </Link>{' '}
                                    for the current week.
                                </>
                            )}
                        </div>
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="w-full text-left text-sm text-slate-700">
                                <thead className="border-b border-slate-200 bg-slate-50 text-xs font-semibold uppercase text-slate-500">
                                    <tr>
                                        <th className="px-4 py-3">Week Period</th>
                                        <th className="px-4 py-3">Status</th>
                                        <th className="px-4 py-3 text-right">Total Hours</th>
                                        <th className="px-4 py-3">Approved / Reviewed By</th>
                                        <th className="px-4 py-3 text-right">Action</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100">
                                    {my_timesheets.data.map((ts) => (
                                        <tr key={ts.id} className="hover:bg-slate-50">
                                            <td className="px-4 py-3 font-medium text-slate-900">
                                                <span className="font-mono text-xs">
                                                    {ts.week_start_date} – {ts.week_end_date}
                                                </span>
                                            </td>
                                            <td className="px-4 py-3">{statusBadge(ts.status)}</td>
                                            <td className="px-4 py-3 text-right font-semibold text-slate-900">
                                                {ts.project_hours !== undefined && ts.project_hours !== null && selectedProjectId ? (
                                                    <>
                                                        <span>{Number(ts.project_hours).toFixed(2)} h</span>
                                                        <span className="block text-[11px] font-normal text-slate-400">
                                                            ({Number(ts.total_hours).toFixed(2)} h total)
                                                        </span>
                                                    </>
                                                ) : (
                                                    `${Number(ts.total_hours).toFixed(2)} h`
                                                )}
                                            </td>
                                            <td className="px-4 py-3 text-xs text-slate-500">
                                                {ts.decider?.name ?? '—'}
                                            </td>
                                            <td className="px-4 py-3 text-right">
                                                <Link
                                                    href={`/timesheets/${ts.id}`}
                                                    className="inline-flex items-center gap-1 text-sm font-semibold text-brand-teal hover:underline"
                                                >
                                                    <IconEye />
                                                </Link>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </Card>
            </div>
        </AccessShell>
    );
}
