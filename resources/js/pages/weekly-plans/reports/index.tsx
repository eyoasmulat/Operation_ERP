import { Link, usePage } from '@inertiajs/react';
import AccessShell from '../../../components/access/access-shell';
import { Badge, Card, linkButton } from '../../../components/access/ui';
import Pagination from '../../../components/common/pagination';
import { humanize } from '../../../lib/projects';
import type { Paginated } from '../../../types/crm';

type Report = {
    id: number;
    report_number: string;
    period_start: string;
    period_end: string;
    status: string;
    owner: string | null;
    reviewer: string | null;
    submitted_at: string | null;
    metrics: { plans: number; planned: number; approved: number; missed: number; carried: number };
};

export default function WeeklyPlanReportsIndex() {
    const { reports } = usePage<{ reports: Paginated<Report> }>().props;

    return (
        <AccessShell title="Weekly management reports" description="Submitted weekly performance summaries for management review.">
            <div className="flex flex-wrap gap-3 text-sm">
                <Link href="/weekly-plans" className={linkButton}>Weekly plans</Link>
                <Link href="/weekly-plans/reports/create" className={linkButton}>Create report</Link>
            </div>
            <Card title="Reports">
                <div className="overflow-x-auto">
                    <table className="min-w-full text-left text-sm">
                        <thead><tr className="border-b border-slate-200"><th className="px-3 py-2">Report</th><th className="px-3 py-2">Period</th><th className="px-3 py-2">Status</th><th className="px-3 py-2">Results</th></tr></thead>
                        <tbody>
                            {reports.data.map((report) => (
                                <tr key={report.id} className="border-b border-slate-100">
                                    <td className="px-3 py-3"><Link href={`/weekly-plans/reports/${report.id}`} className="font-medium text-[#0057C6]">{report.report_number}</Link></td>
                                    <td className="px-3 py-3">{report.period_start} → {report.period_end}</td>
                                    <td className="px-3 py-3"><Badge tone={report.status === 'approved' ? 'green' : report.status === 'returned' ? 'red' : 'amber'}>{humanize(report.status)}</Badge></td>
                                    <td className="px-3 py-3">{report.metrics.approved}/{report.metrics.planned} approved · {report.metrics.missed} missed · {report.metrics.carried} carried</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    {reports.data.length === 0 && <p className="p-3 text-sm text-slate-500">No management reports have been created.</p>}
                </div>
                {reports.data.length > 0 && (
                    <Pagination links={reports.links} from={reports.from} to={reports.to} total={reports.total} />
                )}
            </Card>
        </AccessShell>
    );
}
