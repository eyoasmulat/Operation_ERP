import { Head } from '@inertiajs/react';
import type { ReactNode } from 'react';
import PageHeader from '@/components/common/page-header';
import AppLayout from '@/layouts/app-layout';

type Props = {
    logins: { id: number; at: string | null; ip_address: string | null; user_agent: string | null }[];
    actions: { id: number; at: string | null; event: string | null; description: string | null; subject: string; outcome: string; ip_address: string | null }[];
};

const when = (iso: string | null) => (iso ? new Date(iso).toLocaleString() : '—');

export default function MyActivity({ logins, actions }: Props) {
    return (
        <>
            <Head title="My activity" />
            <PageHeader title="My activity" description="Your own recent sign-ins and actions. Only you can see this page." />

            <section className="mb-8">
                <h2 className="mb-2 text-sm font-semibold">Sign-in history</h2>
                <div className="overflow-x-auto rounded-xl bg-white ring-1 ring-slate-200">
                    <table className="min-w-full divide-y divide-slate-200 text-sm">
                        <thead className="bg-slate-50 text-left text-slate-600">
                            <tr><th scope="col" className="px-4 py-2 font-medium">Time</th><th scope="col" className="px-4 py-2 font-medium">IP address</th><th scope="col" className="px-4 py-2 font-medium">Device</th></tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100">
                            {logins.length === 0 && <tr><td colSpan={3} className="px-4 py-4 text-slate-500">No sign-ins recorded.</td></tr>}
                            {logins.map((row) => (
                                <tr key={row.id}><td className="px-4 py-2 whitespace-nowrap">{when(row.at)}</td><td className="px-4 py-2">{row.ip_address ?? '—'}</td><td className="px-4 py-2 break-all text-xs text-slate-600">{row.user_agent ?? '—'}</td></tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </section>

            <section>
                <h2 className="mb-2 text-sm font-semibold">Last {actions.length} actions</h2>
                <div className="overflow-x-auto rounded-xl bg-white ring-1 ring-slate-200">
                    <table className="min-w-full divide-y divide-slate-200 text-sm">
                        <thead className="bg-slate-50 text-left text-slate-600">
                            <tr><th scope="col" className="px-4 py-2 font-medium">Time</th><th scope="col" className="px-4 py-2 font-medium">Action</th><th scope="col" className="px-4 py-2 font-medium">Record</th><th scope="col" className="px-4 py-2 font-medium">Outcome</th></tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100">
                            {actions.length === 0 && <tr><td colSpan={4} className="px-4 py-4 text-slate-500">No actions recorded.</td></tr>}
                            {actions.map((row) => (
                                <tr key={row.id}><td className="px-4 py-2 whitespace-nowrap">{when(row.at)}</td><td className="px-4 py-2"><span className="font-mono text-xs">{row.event}</span></td><td className="px-4 py-2 text-xs text-slate-600">{row.subject}</td><td className="px-4 py-2">{row.outcome}</td></tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </section>
        </>
    );
}

MyActivity.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
