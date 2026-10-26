import { Head, router } from '@inertiajs/react';
import { type FormEvent, type ReactNode, useState } from 'react';
import PageHeader from '@/components/common/page-header';
import YajraTable, { type YajraColumn } from '@/components/common/yajra-table';
import AppLayout from '@/layouts/app-layout';

type Props = {
    filters: { from: string; to: string };
    expiring: { id: number; user: string | null; permission: string | null; effect: string; expires_at: string | null }[];
    roleCeilings: { id: number; name: string; data_scope: string }[];
};

const columns: YajraColumn[] = [
    { data: 'user', title: 'Person' },
    { data: 'roles', title: 'Roles', searchable: false, orderable: false },
    { data: 'ceilings', title: 'Scope ceilings', searchable: false, orderable: false },
    { data: 'direct', title: 'Direct grants', searchable: false, orderable: false },
    { data: 'temporary', title: 'Temporary grants', searchable: false, orderable: false },
    { data: 'changes', title: 'Changes in period', searchable: false, orderable: false },
];

const field = 'rounded-lg border border-input bg-card px-2.5 py-1.5 text-sm';

export default function AccessReview({ filters, expiring, roleCeilings }: Props) {
    const [from, setFrom] = useState(filters.from);
    const [to, setTo] = useState(filters.to);

    function apply(event: FormEvent) {
        event.preventDefault();
        router.get('/audit-logs/access-review', { from, to }, { preserveState: true });
    }

    return (
        <>
            <Head title="Access review" />
            <PageHeader title="Access review" description="Who holds which roles and grants, what expires soon, and what changed in the period." />

            <form onSubmit={apply} className="mb-4 flex flex-wrap items-end gap-3">
                <label className="text-sm"><span className="mb-1 block text-muted-foreground">From</span><input type="date" value={from} onChange={(e) => setFrom(e.target.value)} className={field} /></label>
                <label className="text-sm"><span className="mb-1 block text-muted-foreground">To</span><input type="date" value={to} onChange={(e) => setTo(e.target.value)} className={field} /></label>
                <button type="submit" className="rounded-lg bg-primary px-3 py-1.5 text-sm font-semibold text-primary-foreground">Apply</button>
            </form>

            <div className="overflow-x-auto">
                <YajraTable ajaxUrl="/audit-logs/access-review/data" columns={columns} order={null} params={{ from: filters.from, to: filters.to }} emptyMessage="No people found." searchPlaceholder="Search name or email…" />
            </div>

            <section className="mt-8">
                <h2 className="mb-2 text-sm font-semibold">Grants expiring in the next 30 days</h2>
                {expiring.length === 0 ? <p className="text-sm text-muted-foreground">None.</p> : (
                    <ul className="space-y-1 text-sm">
                        {expiring.map((grant) => <li key={grant.id}>{grant.user}: {grant.effect} <span className="font-mono text-xs">{grant.permission}</span> until {grant.expires_at ? new Date(grant.expires_at).toLocaleDateString() : '—'}</li>)}
                    </ul>
                )}
            </section>

            <section className="mt-8">
                <h2 className="mb-2 text-sm font-semibold">Role data-scope ceilings</h2>
                <ul className="grid gap-1 text-sm sm:grid-cols-2">
                    {roleCeilings.map((role) => <li key={role.id}>{role.name}: <span className="font-mono text-xs">{role.data_scope}</span></li>)}
                </ul>
            </section>
        </>
    );
}

AccessReview.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
