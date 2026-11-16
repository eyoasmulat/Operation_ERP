import { Head } from '@inertiajs/react';
import { type FormEvent, type ReactNode, useState } from 'react';
import PageHeader from '@/components/common/page-header';
import YajraTable, { type YajraColumn } from '@/components/common/yajra-table';
import AppLayout from '@/layouts/app-layout';

type Props = {
    filters: { from: string; to: string };
};

// These fields define the columns each server-side DataTable displays.
const loginColumns: YajraColumn[] = [
    { data: 'created_at', title: 'Time', searchable: false, orderable: false },
    { data: 'device', title: 'Device', searchable: false, orderable: false },
    { data: 'user_agent', title: 'Browser and details', searchable: false, orderable: false },
    { data: 'ip_address', title: 'IP address', searchable: false, orderable: false },
];

const actionColumns: YajraColumn[] = [
    { data: 'created_at', title: 'Time', searchable: false, orderable: false },
    { data: 'event', title: 'Action', searchable: false, orderable: false },
    { data: 'subject_type', title: 'Record', searchable: false, orderable: false },
    { data: 'outcome', title: 'Outcome', searchable: false, orderable: false },
];

const field = 'rounded-lg border border-input bg-card px-2.5 py-1.5 text-sm';

export default function MyActivity({ filters }: Props) {
    // Keep typed values separate from applied values so tables refresh only after Apply or Reset.
    const [from, setFrom] = useState(filters.from);
    const [to, setTo] = useState(filters.to);
    const [outcome, setOutcome] = useState('');
    const [applied, setApplied] = useState({ from: filters.from, to: filters.to, outcome: '' });

    function apply(event: FormEvent) {
        event.preventDefault();
        setApplied({ from, to, outcome });
    }

    function reset() {
        setFrom('');
        setTo('');
        setOutcome('');
        setApplied({ from: '', to: '', outcome: '' });
    }

    return (
        <>
            <Head title="My activity" />
            <PageHeader title="My activity" description="Your own sign-ins and actions. Only you can see this page." />

            {/* Date and outcome controls filter the server-side tables below. */}
            <form onSubmit={apply} className="filter-panel mb-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-4" aria-label="My activity filters">
                <label className="text-sm">
                    <span className="mb-1 block text-muted-foreground">From</span>
                    <input type="date" value={from} onChange={(event) => setFrom(event.target.value)} className={field} />
                </label>
                <label className="text-sm">
                    <span className="mb-1 block text-muted-foreground">To</span>
                    <input type="date" value={to} onChange={(event) => setTo(event.target.value)} className={field} />
                </label>
                <label className="text-sm">
                    <span className="mb-1 block text-muted-foreground">Action outcome</span>
                    <select value={outcome} onChange={(event) => setOutcome(event.target.value)} className={field}>
                        <option value="">All outcomes</option>
                        <option value="success">Success</option>
                        <option value="denied">Denied</option>
                        <option value="failed">Failed</option>
                    </select>
                </label>
                <div className="flex items-end gap-2">
                    <button type="submit" className="rounded-lg bg-primary px-3 py-1.5 text-sm font-semibold text-primary-foreground">Apply filters</button>
                    <button type="button" onClick={reset} className="rounded-lg px-3 py-1.5 text-sm font-semibold text-muted-foreground ring-1 ring-border hover:bg-secondary">Reset</button>
                </div>
            </form>

            <section className="mb-8">
                <h2 className="mb-2 text-sm font-semibold">Sign-in history</h2>
                <div className="overflow-x-auto">
                    {/* This table requests only sign-in rows and provides search, page-size, and paging controls. */}
                    <YajraTable
                        ajaxUrl="/my/activity?table=logins"
                        columns={loginColumns}
                        order={null}
                        pageLength={10}
                        params={{ from: applied.from, to: applied.to }}
                        searchPlaceholder="Search IP or browser…"
                        emptyMessage="No sign-ins match these filters."
                        itemsLabel="sign-ins"
                    />
                </div>
            </section>

            <section>
                <h2 className="mb-2 text-sm font-semibold">Actions</h2>
                <div className="overflow-x-auto">
                    {/* The actions table also receives the selected outcome filter. */}
                    <YajraTable
                        ajaxUrl="/my/activity?table=actions"
                        columns={actionColumns}
                        order={null}
                        pageLength={10}
                        params={{ from: applied.from, to: applied.to, outcome: applied.outcome }}
                        searchPlaceholder="Search actions or records…"
                        emptyMessage="No actions match these filters."
                        itemsLabel="actions"
                    />
                </div>
            </section>
        </>
    );
}

MyActivity.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
