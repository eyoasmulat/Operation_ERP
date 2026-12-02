import { useState } from 'react';
import { Head, Link } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowRight,
    Ban,
    Check,
    CircleDot,
    Clock,
    FileCheck2,
    GitBranch,
    PackageCheck,
    Send,
    ShieldCheck,
    Truck,
    Warehouse,
    X,
} from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
import { cn } from '@/lib/utils';

/* ──────────────────────────────────────────────────────────────────────────
 * Shared pill / tone system (same visual language as the Access
 * Management workflow engine page).
 * ────────────────────────────────────────────────────────────────────────── */

const tones: Record<string, { pill: string; dot: string; soft: string }> = {
    slate:   { pill: 'border border-[#D5DEEC] bg-[#EEF3FA] text-[#5B6B86]', dot: 'bg-[#5B6B86]', soft: 'bg-[#EEF3FA]' },
    blue:    { pill: 'border border-[#C9DAF4] bg-[#E8F1FF] text-[#003F94]', dot: 'bg-[#003F94]', soft: 'bg-[#E8F1FF]' },
    emerald: { pill: 'border border-[#ABEFC6] bg-[#ECFDF3] text-[#067647]', dot: 'bg-[#067647]', soft: 'bg-[#ECFDF3]' },
    amber:   { pill: 'border border-[#FDE68A] bg-[#FFF1CF] text-[#6B4200]', dot: 'bg-[#6B4200]', soft: 'bg-[#FFF1CF]' },
    rose:    { pill: 'border border-[#FECDCA] bg-[#FEF3F2] text-[#B42318]', dot: 'bg-[#B42318]', soft: 'bg-[#FEF3F2]' },
    violet:  { pill: 'border border-[#DCCEFB] bg-[#F4F0FE] text-[#5925DC]', dot: 'bg-[#5925DC]', soft: 'bg-[#F4F0FE]' },
    cyan:    { pill: 'border border-[#C3F0F8] bg-[#EFFAFC] text-[#0E7490]', dot: 'bg-[#0E7490]', soft: 'bg-[#EFFAFC]' },
};

function StatusPill({ tone, label, size = 'md' }: { tone: keyof typeof tones | string; label: string; size?: 'md' | 'lg' }) {
    const t = tones[tone] ?? tones.slate;
    return (
        <span
            className={cn(
                'inline-flex items-center gap-2 rounded-full font-semibold whitespace-nowrap',
                size === 'lg' ? 'h-8 px-3.5 text-[13px]' : 'h-[26px] px-3 text-[12.5px]',
                t.pill,
            )}
        >
            <span aria-hidden className={cn('rounded-full', size === 'lg' ? 'size-2' : 'size-[7px]', t.dot)} />
            {label}
        </span>
    );
}

function RuleBadge({ tone, icon, children }: { tone: 'muted' | 'blue' | 'amber' | 'emerald' | 'rose'; icon?: React.ReactNode; children: string }) {
    return (
        <span
            className={cn(
                'inline-flex h-6 items-center gap-1.5 rounded-full px-2.5 text-[11.5px] font-semibold whitespace-nowrap',
                tone === 'muted' && 'border border-[#D5DEEC] bg-[#EEF3FA] text-[#5B6B86]',
                tone === 'blue' && 'border border-[#C9DAF4] bg-[#E8F1FF] text-[#003F94]',
                tone === 'amber' && 'border border-[#FDE68A] bg-[#FFF1CF] text-[#6B4200]',
                tone === 'emerald' && 'border border-[#ABEFC6] bg-[#ECFDF3] text-[#067647]',
                tone === 'rose' && 'border border-[#FECDCA] bg-[#FEF3F2] text-[#B42318]',
            )}
        >
            {icon}
            {children}
        </span>
    );
}

/* ──────────────────────────────────────────────────────────────────────────
 * Workflow definitions
 * ────────────────────────────────────────────────────────────────────────── */

type WorkflowStatus = {
    key: string;
    label: string;
    tone: keyof typeof tones;
    icon: React.ReactNode;
    note: string;
    flags: { tone: 'muted' | 'blue' | 'amber' | 'emerald' | 'rose'; label: string; icon?: React.ReactNode }[];
};

type WorkflowTransition = {
    from: string;
    to: string;
    permission: string;
    effect: string;
    guards: string[];
    tone: 'muted' | 'blue' | 'amber' | 'emerald' | 'rose';
};

type WorkflowDef = {
    key: string;
    navLabel: string;
    name: string;
    description: string;
    trigger: string;
    heroIcon: React.ReactNode;
    statuses: WorkflowStatus[];
    transitions: WorkflowTransition[];
    facts: { label: string; value: string }[];
};

const definitions: WorkflowDef[] = [
    {
        key: 'item',
        navLabel: 'Item lifecycle',
        name: 'Individually managed item',
        description:
            'Lifecycle for assets tracked one unit at a time (laptops, tools, vehicles). Quantity-based stock never enters this lifecycle — it uses calculated stock status instead.',
        trigger: 'Status change',
        heroIcon: <PackageCheck className="size-4" />,
        facts: [
            { label: 'Trigger', value: 'Status change' },
            { label: 'Applies to', value: 'Track-individually items' },
            { label: 'Terminal states', value: 'Disposed, Lost' },
            { label: 'Audit', value: 'Every move logged' },
        ],
        statuses: [
            { key: 'available', label: 'Available', tone: 'emerald', icon: <Check className="size-4" />, note: 'In warehouse, free to assign or issue.', flags: [{ tone: 'emerald', label: 'Assignable' }] },
            { key: 'assigned', label: 'Assigned', tone: 'blue', icon: <CircleDot className="size-4" />, note: 'Held by an employee; return or loss expected.', flags: [{ tone: 'blue', label: 'Has holder' }] },
            { key: 'under_maintenance', label: 'Under maintenance', tone: 'amber', icon: <Clock className="size-4" />, note: 'Being repaired or serviced; unavailable.', flags: [{ tone: 'amber', label: 'Unavailable' }] },
            { key: 'damaged', label: 'Damaged', tone: 'rose', icon: <AlertTriangle className="size-4" />, note: 'Detected damage, awaiting decision.', flags: [{ tone: 'rose', label: 'Needs review' }] },
            { key: 'lost', label: 'Lost', tone: 'slate', icon: <X className="size-4" />, note: 'Cannot be located; write-off candidate.', flags: [{ tone: 'muted', label: 'Terminal' }] },
            { key: 'retired', label: 'Retired', tone: 'slate', icon: <Ban className="size-4" />, note: 'Removed from active use, still in custody.', flags: [{ tone: 'muted', label: 'Awaiting disposal' }] },
            { key: 'disposed', label: 'Disposed', tone: 'slate', icon: <TrashIcon />, note: 'Final — physically written off.', flags: [{ tone: 'muted', label: 'Final' }] },
        ],
        transitions: [
            { from: 'Available', to: 'Assigned', permission: 'inventory.assignments_manage', effect: 'Holder recorded, responsibility transfers to employee.', guards: ['Item must be individually tracked', 'Quantity ≥ 1'], tone: 'blue' },
            { from: 'Assigned', to: 'Available', permission: 'inventory.assignments_manage', effect: 'Return processed; condition recorded; stock restored.', guards: ['Return date', 'Condition after'], tone: 'emerald' },
            { from: 'Assigned', to: 'Damaged', permission: 'inventory.assignments_manage', effect: 'Return with poor/damaged condition flag.', guards: ['Condition = damaged/poor'], tone: 'rose' },
            { from: 'Assigned', to: 'Lost', permission: 'inventory.assignments_manage', effect: 'Assignment closed as lost; quantity reduced.', guards: ['Loss note required'], tone: 'muted' },
            { from: 'Available / Damaged', to: 'Under maintenance', permission: 'inventory.items_manage', effect: 'Sent for service; blocked from assignment.', guards: [], tone: 'amber' },
            { from: 'Under maintenance', to: 'Available', permission: 'inventory.items_manage', effect: 'Repair complete; back in circulation.', guards: [], tone: 'emerald' },
            { from: 'Any active state', to: 'Retired', permission: 'inventory.items_manage', effect: 'Removed from circulation, held pending disposal.', guards: ['Approval'], tone: 'muted' },
            { from: 'Retired', to: 'Disposed', permission: 'inventory.items_manage', effect: 'Final write-off; quantity removed permanently.', guards: ['Disposal approval'], tone: 'muted' },
        ],
    },
    {
        key: 'request',
        navLabel: 'Material request',
        name: 'Material request',
        description:
            'Requesters ask for stock, a manager approves, and the store officer issues. Approval reserves quantity; actual stock only decreases at issue time.',
        trigger: 'Status change',
        heroIcon: <FileCheck2 className="size-4" />,
        facts: [
            { label: 'Trigger', value: 'Status change' },
            { label: 'Reserves stock', value: 'On approval' },
            { label: 'Stock impact', value: 'On issue only' },
            { label: 'Rejection', value: 'Reason required' },
        ],
        statuses: [
            { key: 'draft', label: 'Draft', tone: 'slate', icon: <GitBranch className="size-4" />, note: 'Editable by the requester; lines can change.', flags: [{ tone: 'muted', label: 'Editable' }] },
            { key: 'submitted', label: 'Submitted', tone: 'blue', icon: <Send className="size-4" />, note: 'Waiting in the approval queue.', flags: [{ tone: 'blue', label: 'Approval queue' }] },
            { key: 'approved', label: 'Approved', tone: 'emerald', icon: <Check className="size-4" />, note: 'Quantity reserved against warehouse stock.', flags: [{ tone: 'emerald', label: 'Reserved' }] },
            { key: 'rejected', label: 'Rejected', tone: 'rose', icon: <X className="size-4" />, note: 'Closed with a documented reason.', flags: [{ tone: 'rose', label: 'Reason required' }] },
            { key: 'partially_fulfilled', label: 'Partially fulfilled', tone: 'amber', icon: <Truck className="size-4" />, note: 'Some lines issued, remainder pending.', flags: [{ tone: 'amber', label: 'In progress' }] },
            { key: 'fulfilled', label: 'Fulfilled', tone: 'emerald', icon: <PackageCheck className="size-4" />, note: 'All requested quantity issued.', flags: [{ tone: 'emerald', label: 'Complete' }] },
            { key: 'closed', label: 'Closed', tone: 'slate', icon: <Ban className="size-4" />, note: 'Confirmed and archived for reporting.', flags: [{ tone: 'muted', label: 'Final' }] },
        ],
        transitions: [
            { from: 'Draft', to: 'Submitted', permission: 'inventory.requests_create', effect: 'Locks the lines and places the request in the approval queue.', guards: ['At least one line'], tone: 'blue' },
            { from: 'Submitted', to: 'Approved', permission: 'inventory.requests_approve', effect: 'Reserves quantity per line against the warehouse.', guards: ['Sufficient stock'], tone: 'emerald' },
            { from: 'Submitted', to: 'Rejected', permission: 'inventory.requests_approve', effect: 'Releases any reservations and closes the request.', guards: ['Reject reason required'], tone: 'rose' },
            { from: 'Approved', to: 'Partially fulfilled', permission: 'inventory.requests_issue', effect: 'Issues available lines; stock decreases per issued line.', guards: ['Issue quantities ≤ requested'], tone: 'amber' },
            { from: 'Approved / Partially fulfilled', to: 'Fulfilled', permission: 'inventory.requests_issue', effect: 'All remaining quantity issued; reservations cleared.', guards: [], tone: 'emerald' },
            { from: 'Fulfilled / Rejected', to: 'Closed', permission: 'inventory.requests_view', effect: 'Archived; feeds consumption reporting.', guards: [], tone: 'muted' },
        ],
    },
    {
        key: 'transfer',
        navLabel: 'Stock transfer',
        name: 'Stock transfer',
        description:
            'Two-phase move between warehouses: dispatch removes stock at the source, receive adds it at the destination. While in transit the stock is unavailable at both ends.',
        trigger: 'Status change',
        heroIcon: <Truck className="size-4" />,
        facts: [
            { label: 'Trigger', value: 'Status change' },
            { label: 'Phases', value: 'Dispatch → Receive' },
            { label: 'In-transit stock', value: 'Unavailable' },
            { label: 'Cancellation', value: 'Before dispatch only' },
        ],
        statuses: [
            { key: 'draft', label: 'Draft', tone: 'slate', icon: <GitBranch className="size-4" />, note: 'Prepared, stock not yet touched.', flags: [{ tone: 'muted', label: 'Cancellable' }] },
            { key: 'in_transit', label: 'In transit', tone: 'amber', icon: <Truck className="size-4" />, note: 'Dispatched; awaiting destination receipt.', flags: [{ tone: 'amber', label: 'Committed' }] },
            { key: 'received', label: 'Received', tone: 'emerald', icon: <Warehouse className="size-4" />, note: 'Destination confirmed; balances updated.', flags: [{ tone: 'emerald', label: 'Final' }] },
            { key: 'cancelled', label: 'Cancelled', tone: 'rose', icon: <X className="size-4" />, note: 'Aborted before dispatch.', flags: [{ tone: 'rose', label: 'Final' }] },
        ],
        transitions: [
            { from: 'Draft', to: 'In transit', permission: 'inventory.transfers_dispatch', effect: 'Source warehouse stock-out recorded; quantity locked in transit.', guards: ['Sufficient source stock', 'Different destination warehouse'], tone: 'amber' },
            { from: 'In transit', to: 'Received', permission: 'inventory.transfers_receive', effect: 'Destination warehouse stock-in recorded; balances reconcile.', guards: ['Quantity received optional (partial allowed)'], tone: 'emerald' },
            { from: 'Draft', to: 'Cancelled', permission: 'inventory.transfers_create', effect: 'No stock effect; archived for reference.', guards: ['Must not be dispatched yet'], tone: 'rose' },
        ],
    },
];

function TrashIcon() {
    return (
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" className="size-4">
            <path d="M3 6h18" />
            <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6" />
            <path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2" />
        </svg>
    );
}

/* ──────────────────────────────────────────────────────────────────────────
 * Lifecycle stepper — visual flow of the main happy path
 * ────────────────────────────────────────────────────────────────────────── */

function LifecycleFlow({ def }: { def: WorkflowDef }) {
    // Pick the happy-path ordering for display from statuses' declared order.
    const flow = def.statuses.filter((s) => !['lost', 'damaged', 'rejected', 'cancelled', 'under_maintenance', 'partially_fulfilled'].includes(s.key));

    return (
        <ol className="flex flex-col gap-0 md:flex-row md:items-stretch md:gap-0" aria-label="Lifecycle happy path">
            {flow.map((status, index) => {
                const isLast = index === flow.length - 1;
                const t = tones[status.tone] ?? tones.slate;
                return (
                    <li key={status.key} className="flex flex-1 md:contents">
                        <div className="flex flex-1 items-start gap-3 border-b border-dashed border-border py-4 md:min-w-0 md:flex-col md:items-center md:gap-2 md:border-b-0 md:py-0">
                            <div className="relative flex flex-col items-center">
                                <span
                                    className={cn(
                                        'grid size-11 shrink-0 place-items-center rounded-full border-2 bg-card text-foreground',
                                        index === 0 ? 'border-emerald-300' : isLast ? 'border-border' : 'border-border',
                                    )}
                                >
                                    <span aria-hidden className="grid size-6 place-items-center rounded-full text-white">{status.icon}</span>
                                </span>
                                <span aria-hidden className={cn('absolute inset-0 -z-10 rounded-full', t.soft)} />
                            </div>
                            <div className="md:mt-2 md:text-center">
                                <p className="text-[13.5px] font-bold text-foreground">{status.label}</p>
                                <p className="mt-0.5 text-[11.5px] leading-snug text-muted-foreground">{status.note}</p>
                            </div>
                        </div>
                        {!isLast && (
                            <div className="flex items-center justify-center px-1 py-4 md:py-0" aria-hidden>
                                <ArrowRight className="size-4 shrink-0 text-muted-foreground/60 md:rotate-0" />
                            </div>
                        )}
                    </li>
                );
            })}
        </ol>
    );
}

/* ──────────────────────────────────────────────────────────────────────────
 * Page
 * ────────────────────────────────────────────────────────────────────────── */

export default function InventoryWorkflowsIndex() {
    const [activeKey, setActiveKey] = useState('item');
    const def = definitions.find((d) => d.key === activeKey) ?? definitions[0];

    return (
        <AccessShell
            title="Status Workflows"
            description="Statuses, allowed moves, and rules enforced by the inventory services. Every transition is validated server-side and written to the audit log."
            breadcrumbs={[{ label: 'Inventory', href: '/inventory/items' }, { label: 'Status Workflows' }]}
        >
            <Head title="Status Workflows - Inventory" />

            {/* Type navigation — same style as the Access workflow engine */}
            <nav className="no-scrollbar -mt-2 flex gap-7 overflow-x-auto border-b border-border" aria-label="Workflow type">
                {definitions.map((item) => (
                    <button
                        key={item.key}
                        type="button"
                        onClick={() => setActiveKey(item.key)}
                        aria-current={item.key === activeKey ? 'page' : undefined}
                        className={cn(
                            '-mb-px inline-flex h-12 shrink-0 items-center gap-2 border-b-2 text-sm font-medium whitespace-nowrap transition-colors',
                            item.key === activeKey
                                ? 'border-primary font-semibold text-primary'
                                : 'border-transparent text-muted-foreground hover:text-foreground',
                        )}
                    >
                        {item.heroIcon}
                        {item.navLabel}
                    </button>
                ))}
            </nav>

            {/* Definition header */}
            <section className="mt-6 rounded-2xl border border-border bg-card p-6" aria-label="Workflow definition">
                <div className="flex flex-wrap items-center gap-2.5">
                    <h2 className="text-base font-bold tracking-tight text-foreground">{def.name}</h2>
                    <span className="inline-flex h-6 items-center gap-1.5 rounded-full border border-[#C9DAF4] bg-[#E8F1FF] px-2.5 text-[11.5px] font-semibold text-[#003F94]">
                        <ShieldCheck className="size-3.5" />
                        Server-enforced
                    </span>
                    <span className="inline-flex h-6 items-center gap-1.5 rounded-full border border-[#ABEFC6] bg-[#ECFDF3] px-2.5 text-[11.5px] font-semibold text-[#067647]">
                        <GitBranch className="size-3.5" />
                        {def.transitions.length} allowed moves
                    </span>
                </div>
                <p className="mt-1.5 max-w-3xl text-sm leading-relaxed text-muted-foreground">{def.description}</p>

                <dl className="mt-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    {def.facts.map((fact) => (
                        <div key={fact.label} className="rounded-xl bg-muted/70 px-5 py-4">
                            <dt className="text-xs text-muted-foreground">{fact.label}</dt>
                            <dd className="mt-1 text-base font-bold text-foreground">{fact.value}</dd>
                        </div>
                    ))}
                </dl>
            </section>

            {/* Lifecycle flow */}
            <section className="mt-6 rounded-2xl border border-border bg-card p-6" aria-label="Lifecycle">
                <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h3 className="text-base font-bold tracking-tight text-foreground">Lifecycle</h3>
                        <p className="mt-1 text-sm text-muted-foreground">The happy path from start to finish. Alternative exits are listed in the transitions below.</p>
                    </div>
                </div>
                <div className="mt-4 overflow-x-auto pb-1">
                    <LifecycleFlow def={def} />
                </div>
            </section>

            {/* Status cards */}
            <section className="mt-6 rounded-2xl border border-border bg-card p-6" aria-label="Statuses">
                <h3 className="text-base font-bold tracking-tight text-foreground">Statuses</h3>
                <p className="mt-1 text-sm text-muted-foreground">Every state this record can hold, with its behavioral rules.</p>

                <ul className="mt-5 grid grid-cols-1 gap-3 sm:grid-cols-2 md:grid-cols-3 xl:grid-cols-4">
                    {def.statuses.map((status) => {
                        const t = tones[status.tone] ?? tones.slate;
                        return (
                            <li key={status.key} className="flex min-w-0 flex-col justify-between rounded-xl border border-border bg-card p-4">
                                <div>
                                    <div className="flex min-w-0 items-center gap-2">
                                        <span aria-hidden className={cn('grid size-7 shrink-0 place-items-center rounded-lg text-white', t.dot)}>
                                            <span className="[&>svg]:size-3.5">{status.icon}</span>
                                        </span>
                                        <span className="truncate text-sm font-semibold text-foreground">{status.label}</span>
                                    </div>
                                    <p className="mt-1 font-mono text-[11.5px] text-slate-400">{status.key}</p>
                                    <p className="mt-2 min-h-[32px] text-[12.5px] leading-snug text-muted-foreground">{status.note}</p>
                                </div>
                                <div className="mt-2.5 flex flex-wrap gap-1">
                                    {status.flags.map((flag) => (
                                        <RuleBadge key={flag.label} tone={flag.tone} icon={flag.icon}>{flag.label}</RuleBadge>
                                    ))}
                                </div>
                            </li>
                        );
                    })}
                </ul>
            </section>

            {/* Allowed transitions */}
            <section className="mt-6 rounded-2xl border border-border bg-card p-6" aria-label="Allowed moves">
                <h3 className="text-base font-bold tracking-tight text-foreground">Allowed moves &amp; rules</h3>
                <p className="mt-1 text-sm text-muted-foreground">
                    Backend services validate each move, check its guards, apply the stock effect, and record an audit entry.
                </p>

                <div className="mt-5 space-y-2.5">
                    {def.transitions.map((transition, index) => (
                        <div
                            key={`${transition.from}-${transition.to}-${index}`}
                            className="grid grid-cols-1 items-center gap-3 rounded-xl border border-border bg-background/40 px-4 py-3.5 md:grid-cols-[minmax(0,2fr)_auto_minmax(0,2fr)_minmax(0,3fr)]"
                        >
                            {/* From */}
                            <div className="flex min-w-0 items-center gap-2">
                                <span className="shrink-0 text-[10px] font-bold tracking-wider text-muted-foreground uppercase">From</span>
                                <span className="min-w-0 truncate text-[13.5px] font-semibold text-foreground">{transition.from}</span>
                            </div>

                            {/* Arrow */}
                            <div className="flex items-center gap-1.5" aria-hidden>
                                <ArrowRight className="size-4 text-muted-foreground/60" />
                            </div>

                            {/* To */}
                            <div className="flex min-w-0 items-center gap-2">
                                <span className="shrink-0 text-[10px] font-bold tracking-wider text-muted-foreground uppercase">To</span>
                                <RuleBadge tone={transition.tone}>{transition.to}</RuleBadge>
                            </div>

                            {/* Effect + guards */}
                            <div className="min-w-0">
                                <p className="text-[12.5px] leading-snug text-muted-foreground">{transition.effect}</p>
                                <div className="mt-1.5 flex flex-wrap items-center gap-1.5">
                                    <span className="inline-flex items-center gap-1 rounded-md border border-border bg-muted/40 px-1.5 py-0.5 font-mono text-[10.5px] text-muted-foreground">
                                        <ShieldCheck className="size-3" />
                                        {transition.permission}
                                    </span>
                                    {transition.guards.map((guard) => (
                                        <span key={guard} className="inline-flex items-center gap-1 rounded-md border border-[#FDE68A] bg-[#FFF1CF] px-1.5 py-0.5 text-[10.5px] font-semibold text-[#6B4200]">
                                            <AlertTriangle className="size-3" />
                                            {guard}
                                        </span>
                                    ))}
                                </div>
                            </div>
                        </div>
                    ))}
                </div>
            </section>

            {/* Where to operate */}
            <section className="mt-6 rounded-2xl border border-border bg-card p-6" aria-label="Where to operate">
                <h3 className="text-base font-bold tracking-tight text-foreground">Operate this workflow</h3>
                <div className="mt-4 grid gap-3 sm:grid-cols-3">
                    {def.key === 'item' && (
                        <>
                            <Link href="/inventory/assignments" className="group rounded-xl border border-border bg-background/40 p-4 transition-colors hover:border-primary/40">
                                <p className="text-[13px] font-bold text-foreground group-hover:text-primary">Assignments</p>
                                <p className="mt-1 text-[12px] text-muted-foreground">Assign and return individually tracked items.</p>
                            </Link>
                            <Link href="/inventory/items" className="group rounded-xl border border-border bg-background/40 p-4 transition-colors hover:border-primary/40">
                                <p className="text-[13px] font-bold text-foreground group-hover:text-primary">Items</p>
                                <p className="mt-1 text-[12px] text-muted-foreground">Manage item status, maintenance, retirement.</p>
                            </Link>
                            <Link href="/inventory/material-requests" className="group rounded-xl border border-border bg-background/40 p-4 transition-colors hover:border-primary/40">
                                <p className="text-[13px] font-bold text-foreground group-hover:text-primary">Material requests</p>
                                <p className="mt-1 text-[12px] text-muted-foreground">Issue stock that was assigned.</p>
                            </Link>
                        </>
                    )}
                    {def.key === 'request' && (
                        <>
                            <Link href="/inventory/material-requests" className="group rounded-xl border border-border bg-background/40 p-4 transition-colors hover:border-primary/40">
                                <p className="text-[13px] font-bold text-foreground group-hover:text-primary">Material requests</p>
                                <p className="mt-1 text-[12px] text-muted-foreground">Create, submit, approve, reject, issue.</p>
                            </Link>
                            <Link href="/inventory/stock-in" className="group rounded-xl border border-border bg-background/40 p-4 transition-colors hover:border-primary/40">
                                <p className="text-[13px] font-bold text-foreground group-hover:text-primary">Stock In</p>
                                <p className="mt-1 text-[12px] text-muted-foreground">Receive goods that will be issued later.</p>
                            </Link>
                            <Link href="/inventory/stock-out" className="group rounded-xl border border-border bg-background/40 p-4 transition-colors hover:border-primary/40">
                                <p className="text-[13px] font-bold text-foreground group-hover:text-primary">Stock Out</p>
                                <p className="mt-1 text-[12px] text-muted-foreground">Direct issues outside the request flow.</p>
                            </Link>
                        </>
                    )}
                    {def.key === 'transfer' && (
                        <>
                            <Link href="/inventory/transfers" className="group rounded-xl border border-border bg-background/40 p-4 transition-colors hover:border-primary/40">
                                <p className="text-[13px] font-bold text-foreground group-hover:text-primary">Stock transfers</p>
                                <p className="mt-1 text-[12px] text-muted-foreground">Create, dispatch, and receive transfers.</p>
                            </Link>
                            <Link href="/inventory/warehouses" className="group rounded-xl border border-border bg-background/40 p-4 transition-colors hover:border-primary/40">
                                <p className="text-[13px] font-bold text-foreground group-hover:text-primary">Warehouses</p>
                                <p className="mt-1 text-[12px] text-muted-foreground">Source and destination locations.</p>
                            </Link>
                            <Link href="/inventory/movements" className="group rounded-xl border border-border bg-background/40 p-4 transition-colors hover:border-primary/40">
                                <p className="text-[13px] font-bold text-foreground group-hover:text-primary">Movements</p>
                                <p className="mt-1 text-[12px] text-muted-foreground">Full ledger of every stock movement.</p>
                            </Link>
                        </>
                    )}
                </div>
            </section>
        </AccessShell>
    );
}
