import { Head, Link, router } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import PageHeader from '../../../components/common/page-header';
import Button from '../../../components/ui/button';
import FormField from '../../../components/ui/form-field';
import Input from '../../../components/ui/input';
import AppLayout from '../../../layouts/app-layout';
import type { Paginated } from '../../../types/crm';

type LogRow = {
    id: number;
    action: string;
    auditable_type: string;
    auditable_id: number;
    created_at: string;
    user?: { id: number; name: string } | null;
};

type Props = {
    filters: { search?: string; status?: string; sort?: string; direction?: string };
    logs: Paginated<LogRow>;
};

export default function AuditLogsSettings({ filters, logs }: Props) {
    function search(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const form = new FormData(event.currentTarget);
        router.get('/crm/settings/audit-logs', { search: String(form.get('search') ?? '') }, { preserveState: true });
    }

    return (
        <>
            <Head title="CRM audit log" />
            <PageHeader title="Audit log" description="Who changed what in CRM." />

            <form onSubmit={search} className="mb-4 flex flex-wrap items-end gap-3">
                <FormField label="Search" htmlFor="search">
                    <Input id="search" name="search" defaultValue={filters.search ?? ''} placeholder="Action or type" />
                </FormField>
                <Button type="submit" variant="secondary">
                    Search
                </Button>
            </form>

            <section className="overflow-hidden rounded-xl bg-white shadow-sm ring-1 ring-slate-200">
                <table className="min-w-full divide-y divide-slate-200 text-sm">
                    <thead className="bg-slate-50 text-left text-slate-600">
                        <tr>
                            <th className="px-4 py-3 font-medium">When</th>
                            <th className="px-4 py-3 font-medium">Who</th>
                            <th className="px-4 py-3 font-medium">Action</th>
                            <th className="px-4 py-3 font-medium">Record</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                        {logs.data.length === 0 && (
                            <tr>
                                <td colSpan={4} className="px-4 py-6 text-slate-500">
                                    No audit entries yet.
                                </td>
                            </tr>
                        )}
                        {logs.data.map((log) => (
                            <tr key={log.id}>
                                <td className="px-4 py-3 whitespace-nowrap text-slate-600">{log.created_at}</td>
                                <td className="px-4 py-3">{log.user?.name ?? '—'}</td>
                                <td className="px-4 py-3">{log.action}</td>
                                <td className="px-4 py-3 font-mono text-xs text-slate-600">
                                    {log.auditable_type} #{log.auditable_id}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </section>

            {logs.links.length > 3 && (
                <nav className="mt-4 flex flex-wrap gap-2">
                    {logs.links.map((link, index) =>
                        link.url ? (
                            <Link
                                key={index}
                                href={link.url}
                                className={`rounded-md px-3 py-1 text-sm ${link.active ? 'bg-slate-900 text-white' : 'bg-white text-slate-700 ring-1 ring-slate-200'}`}
                                dangerouslySetInnerHTML={{ __html: link.label }}
                            />
                        ) : (
                            <span key={index} className="rounded-md px-3 py-1 text-sm text-slate-400" dangerouslySetInnerHTML={{ __html: link.label }} />
                        ),
                    )}
                </nav>
            )}
        </>
    );
}

AuditLogsSettings.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
