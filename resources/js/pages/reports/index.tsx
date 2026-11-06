import { Head, Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import PageHeader from '../../components/common/page-header';
import AppLayout from '../../layouts/app-layout';

type Item = { key: string; title: string; description: string };
type Group = { name: string; reports: Item[] };

export default function ReportsIndex({ groups }: { groups: Group[] }) {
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

            {groups.map((group) => (
                <section key={group.name} className="mb-8">
                    <h2 className="mb-3 text-sm font-semibold uppercase tracking-wide text-slate-500">{group.name}</h2>
                    <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                        {group.reports.map((report) => (
                            <Link
                                key={report.key}
                                href={`/reports/${report.key}`}
                                className="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm transition hover:border-slate-300 hover:shadow"
                            >
                                <h3 className="text-base font-semibold text-slate-900">{report.title}</h3>
                                <p className="mt-1 text-sm text-slate-500">{report.description}</p>
                            </Link>
                        ))}
                    </div>
                </section>
            ))}
        </>
    );
}

ReportsIndex.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
