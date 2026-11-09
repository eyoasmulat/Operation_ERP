import { Head } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import PageHeader from '../../components/common/page-header';
import YajraTable, { type YajraColumn } from '../../components/common/yajra-table';
import { ReportDonut, type ReportPoint } from '../../components/reports/report-charts';
import AppLayout from '../../layouts/app-layout';

type Item = { key: string; title: string; description: string };
type Group = { name: string; reports: Item[] };

const columns: YajraColumn[] = [
    { data: 'group', title: 'Group' },
    { data: 'title', title: 'Report', reportCell: true },
    { data: 'description', title: 'What it shows' },
];

const field = 'rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-slate-500 focus:outline-none';

export default function ReportsIndex({ groups }: { groups: Group[] }) {
    const [group, setGroup] = useState('');
    const points: ReportPoint[] = groups.map((item) => ({
        key: item.name,
        label: item.name,
        value: item.reports.length,
    }));

    return (
        <>
            <Head title="Reports" />
            <PageHeader
                variant="hero"
                title="Reports"
                description="Operational, management and HR reports. Every report only contains what you are allowed to see."
            />

            {groups.length === 0 && (
                <p className="rounded-2xl border border-dashed border-slate-300 bg-white p-8 text-center text-sm text-slate-500">
                    No reports are available for your role yet.
                </p>
            )}

            {groups.length > 0 && (
                <>
                    <section className="mb-8 rounded-2xl border border-slate-200 bg-white p-4">
                        <h2 className="text-sm font-semibold text-slate-900">Reports by group</h2>
                        <p className="mt-1 text-xs text-slate-500">How many reports you can open in each group.</p>
                        <div className="mt-3">
                            <ReportDonut points={points} />
                        </div>
                    </section>

                    <section className="mb-8">
                        <form
                            className="mb-3 flex flex-wrap items-end gap-3 rounded-2xl border border-slate-200 bg-white p-4"
                            onSubmit={(event) => event.preventDefault()}
                        >
                            <label className="flex flex-col gap-1 text-xs font-medium text-slate-600">
                                Group
                                <select className={field} value={group} onChange={(event) => setGroup(event.target.value)}>
                                    <option value="">All groups</option>
                                    {groups.map((item) => (
                                        <option key={item.name} value={item.name}>
                                            {item.name}
                                        </option>
                                    ))}
                                </select>
                            </label>
                        </form>
                        <YajraTable
                            ajaxUrl="/reports/catalog-data"
                            columns={columns}
                            order={[1, 'asc']}
                            pageLength={15}
                            controls="paging"
                            params={group === '' ? {} : { group }}
                            emptyMessage="No reports are available for your role yet."
                            itemsLabel="reports"
                        />
                    </section>
                </>
            )}
        </>
    );
}

ReportsIndex.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
