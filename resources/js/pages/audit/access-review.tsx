import { Head, router } from '@inertiajs/react';
import { type FormEvent, type ReactNode, useState } from 'react';
import { formatDataScope, titleCase } from '@/components/audit/audit-format';
import PageHeader from '@/components/common/page-header';
import YajraTable, { type YajraColumn } from '@/components/common/yajra-table';
import { Badge } from '@/components/shadcn/badge';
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
                    <ul className="space-y-1.5 text-sm">
                        {expiring.map((grant) => (
                            <li key={grant.id} className="flex flex-wrap items-center gap-2">
                                <span className="font-medium text-foreground">{grant.user ?? 'Unknown user'}</span>
                                <Badge className={grant.effect === 'allow' ? 'bg-emerald-50 text-emerald-700' : 'bg-red-50 text-red-700'}>
                                    {grant.effect === 'allow' ? 'Allowed' : 'Denied'}
                                </Badge>
                                <span title={grant.permission ?? undefined}>{titleCase(grant.permission) || 'Permission'}</span>
                                <span className="text-muted-foreground">
                                    until {grant.expires_at ? new Date(grant.expires_at).toLocaleDateString() : '—'}
                                </span>
                            </li>
                        ))}
                    </ul>
                )}
            </section>

            <section className="mt-8">
                <h2 className="mb-2 text-sm font-semibold">Role data-scope ceilings</h2>
                <ul className="grid gap-1.5 text-sm sm:grid-cols-2">
                    {roleCeilings.map((role) => (
                        <li key={role.id} className="flex items-center justify-between rounded-lg border border-border bg-card px-3 py-2">
                            <span className="font-medium text-foreground">{role.name}</span>
                            <span className="text-xs text-muted-foreground">{formatDataScope(role.data_scope)}</span>
                        </li>
                    ))}
                </ul>
            </section>
        </>
    );
}

AccessReview.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
