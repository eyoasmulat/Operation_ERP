import { Head } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { type FormEvent, type ReactNode, useCallback, useEffect, useMemo, useState } from 'react';
import AuditDrawer from '@/components/audit/audit-drawer';
import PageHeader from '@/components/common/page-header';
import YajraTable, { type YajraColumn } from '@/components/common/yajra-table';
import AppLayout from '@/layouts/app-layout';
import type { AuditFilters, AuditOptions } from '@/types/audit';

type Props = {
    filters: AuditFilters;
    options: AuditOptions;
    can: { export: boolean; sensitive: boolean };
    exportLimit: number;
};

const FILTER_KEYS = ['q', 'module', 'action', 'severity', 'outcome', 'source', 'user_id', 'request_id', 'batch_uuid', 'ip', 'subject_type', 'subject_id', 'from', 'to'] as const;
const STORAGE_KEY = 'audit.savedFilters';

const columns: YajraColumn[] = [
    { data: 'when', title: 'When', searchable: false, orderable: false },
    { data: 'actor', title: 'Who', searchable: false, orderable: false },
    { data: 'event', title: 'Event', searchable: false, orderable: false },
    { data: 'subject', title: 'Record', searchable: false, orderable: false },
    { data: 'severity', title: 'Severity', searchable: false, orderable: false },
    { data: 'outcome', title: 'Outcome', searchable: false, orderable: false },
    { data: 'ip', title: 'IP', searchable: false, orderable: false },
    { data: 'actions', title: '', searchable: false, orderable: false, className: 'text-right' },
];

const field = 'w-full rounded-lg border border-input bg-(--ait-card-header-well) px-2.5 py-1.5 text-sm focus-visible:ring-[3px] focus-visible:ring-ring/30 focus-visible:outline-none';

type Saved = { name: string; filters: Record<string, string> };

function readSaved(): Saved[] {
    try {
        const parsed = JSON.parse(window.localStorage.getItem(STORAGE_KEY) ?? '[]');

        return Array.isArray(parsed) ? parsed : [];
    } catch {
        return [];
    }
}

function writeSaved(items: Saved[]): void {
    try {
        window.localStorage.setItem(STORAGE_KEY, JSON.stringify(items));
    } catch {
        // Storage can be unavailable (private mode, quota): saved filters simply do not persist.
    }
}

const clean = (values: Record<string, string>) => Object.fromEntries(Object.entries(values).filter(([, value]) => value !== ''));

export default function AuditLogsIndex({ filters, options, can, exportLimit }: Props) {
    const initial = useMemo(() => clean(Object.fromEntries(FILTER_KEYS.map((key) => [key, String(filters[key] ?? '')]))), [filters]);
    const [draft, setDraft] = useState<Record<string, string>>(initial);
    const [applied, setApplied] = useState<Record<string, string>>(initial);
    const [selected, setSelected] = useState<number | null>(null);
    const [saved, setSaved] = useState<Saved[]>([]);

    useEffect(() => setSaved(readSaved()), []);

    // Keep the address bar in step with the filters so a view can be shared as a link.
    useEffect(() => {
        const query = new URLSearchParams(applied).toString();
        window.history.replaceState(window.history.state, '', query === '' ? '/audit-logs' : `/audit-logs?${query}`);
    }, [applied]);

    const set = (key: string, value: string) => setDraft((current) => ({ ...current, [key]: value }));

    function apply(event: FormEvent) {
        event.preventDefault();
        setApplied(clean(draft));
    }

    function reset() {
        setDraft({});
        setApplied({});
    }

    function save() {
        const name = window.prompt('Name for this saved filter');

        if (name?.trim()) {
            const next = [...saved.filter((item) => item.name !== name.trim()), { name: name.trim(), filters: clean(draft) }];
            setSaved(next);
            writeSaved(next);
        }
    }

    function remove(name: string) {
        const next = saved.filter((item) => item.name !== name);
        setSaved(next);
        writeSaved(next);
    }

    const onAction = useCallback((action: string, data: DOMStringMap) => {
        if (action === 'open' && data.id) {
            setSelected(Number(data.id));
        }
    }, []);

    const exportUrl = `/audit-logs/export${Object.keys(applied).length ? `?${new URLSearchParams(applied).toString()}` : ''}`;
    const select = (key: string, label: string, values: string[], all: string) => (
        <label className="text-sm">
            <span className="mb-1 block text-muted-foreground">{label}</span>
            <select value={draft[key] ?? ''} onChange={(e) => set(key, e.target.value)} className={field}>
                <option value="">{all}</option>
                {values.map((value) => <option key={value} value={value}>{value}</option>)}
            </select>
        </label>
    );

    return (
        <>
            <Head title="Audit logs" />
            <PageHeader
                variant="hero"
                title="Audit logs"
                description="Who did what, when, and what changed."
                actions={can.export ? (
                    <a href={exportUrl} className="inline-flex items-center gap-2 rounded-lg px-3 py-1.5 text-sm font-semibold text-primary ring-1 ring-border hover:bg-secondary">
                        <Download className="size-4" /> Export CSV
                    </a>
                ) : undefined}
            />

            <form onSubmit={apply} className="filter-panel mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4" aria-label="Audit log filters">
                <label className="text-sm">
                    <span className="mb-1 block text-muted-foreground">Search</span>
                    <input value={draft.q ?? ''} onChange={(e) => set('q', e.target.value)} placeholder="Description or event" className={field} />
                </label>
                {select('module', 'Module', options.modules, 'All modules')}
                {select('action', 'Event', options.actions, 'All events')}
                {select('severity', 'Severity', options.severities, 'Any severity')}
                {select('outcome', 'Outcome', options.outcomes, 'Any outcome')}
                <label className="text-sm">
                    <span className="mb-1 block text-muted-foreground">Who</span>
                    <select value={draft.user_id ?? ''} onChange={(e) => set('user_id', e.target.value)} className={field}>
                        <option value="">Everyone</option>
                        {options.users.map((user) => <option key={user.value} value={user.value}>{user.label}</option>)}
                    </select>
                </label>
                <label className="text-sm">
                    <span className="mb-1 block text-muted-foreground">From</span>
                    <input type="date" value={draft.from ?? ''} onChange={(e) => set('from', e.target.value)} className={field} />
                </label>
                <label className="text-sm">
                    <span className="mb-1 block text-muted-foreground">To</span>
                    <input type="date" value={draft.to ?? ''} onChange={(e) => set('to', e.target.value)} className={field} />
                </label>
                <label className="text-sm sm:col-span-2">
                    <span className="mb-1 block text-muted-foreground">Request id</span>
                    <input value={draft.request_id ?? ''} onChange={(e) => set('request_id', e.target.value)} placeholder="Show everything from one request" className={field} />
                </label>
                <div className="flex flex-wrap items-end gap-2 sm:col-span-2">
                    <button type="submit" className="rounded-lg bg-primary px-3 py-1.5 text-sm font-semibold text-primary-foreground">Filter</button>
                    <button type="button" onClick={reset} className="rounded-lg px-3 py-1.5 text-sm ring-1 ring-border">Reset</button>
                    <button type="button" onClick={save} className="rounded-lg px-3 py-1.5 text-sm ring-1 ring-border">Save filter</button>
                </div>
            </form>

            {saved.length > 0 && (
                <ul className="mb-4 flex flex-wrap gap-2" aria-label="Saved filters">
                    {saved.map((item) => (
                        <li key={item.name} className="inline-flex items-center overflow-hidden rounded-full ring-1 ring-border">
                            <button type="button" onClick={() => { setDraft(item.filters); setApplied(item.filters); }} className="px-3 py-1 text-xs font-semibold hover:bg-secondary">{item.name}</button>
                            <button type="button" onClick={() => remove(item.name)} aria-label={`Delete saved filter ${item.name}`} className="px-2 py-1 text-xs text-muted-foreground hover:bg-secondary">×</button>
                        </li>
                    ))}
                </ul>
            )}

            <div className="overflow-x-auto">
                <YajraTable ajaxUrl="/audit-logs/data" columns={columns} order={null} pageLength={25} params={applied} emptyMessage="No audit entries match these filters." searchPlaceholder="Search description or event…" onAction={onAction} />
            </div>
            {can.export && <p className="mt-2 text-xs text-muted-foreground">Exports are limited to {exportLimit.toLocaleString()} entries; narrow the filters if you hit the limit.</p>}

            <AuditDrawer entryId={selected} onClose={() => setSelected(null)} />
        </>
    );
}

AuditLogsIndex.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
