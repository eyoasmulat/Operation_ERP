import { Link, router, usePage } from '@inertiajs/react';
import { FilePenLine } from 'lucide-react';
import { useState } from 'react';
import AccessShell from '../../components/access/access-shell';
import AttendanceNav from '../../components/attendance/attendance-nav';
import RowActionMenu from '../../components/common/row-action-menu';
import YajraTable, { type YajraColumn } from '../../components/common/yajra-table';
import { DropdownMenuItem } from '../../components/shadcn/dropdown-menu';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '../../components/shadcn/select';
import DateTimeField from '../../components/ui/date-time-field';
import { monthLabel } from '../../lib/attendance';
import { cn } from '../../lib/utils';

type Status = 'pending' | 'approved' | 'rejected' | 'cancelled';

type Props = {
    filters: { status: Status | 'all'; month: string };
    counts: Record<Status, number>;
};

const PILLS: { key: Status; label: string }[] = [
    { key: 'pending', label: 'Pending' },
    { key: 'approved', label: 'Approved' },
    { key: 'rejected', label: 'Rejected' },
    { key: 'cancelled', label: 'Cancelled' },
];

// Stable module-level constants: the tables read these once when they are created.
const tableColumns: YajraColumn[] = [
    { data: 'employee', title: 'Employee' },
    { data: 'requested', title: 'Requested', searchable: false },
    { data: 'change', title: 'Change', orderable: false, searchable: false },
    { data: 'status', title: 'Status', searchable: false },
    { data: 'reviewed_by', title: 'Reviewed by', orderable: false, searchable: false },
    { data: 'review_note', title: 'Review note', orderable: false, searchable: false },
    { data: 'actions', title: 'Actions', orderable: false, searchable: false, className: 'text-right w-16' },
];

const cardColumns: YajraColumn[] = [{ data: 'card', title: 'Request', orderable: false }];

export default function Corrections() {
    const { filters, counts } = usePage<Props>().props;
    const [status, setStatus] = useState<Status | 'all'>(filters.status);
    const [month, setMonth] = useState(filters.month);
    const [reloadKey, setReloadKey] = useState(0);
    const [menu, setMenu] = useState<{ record: number; rect: DOMRect } | null>(null);

    const pending = status === 'pending';
    const reload = () => setReloadKey((key) => key + 1);

    // Keep the address in step with the view so a refresh or a shared link shows the same thing.
    function show(next: { status?: Status | 'all'; month?: string }) {
        const merged = { status: next.status ?? status, month: next.month ?? month };
        setStatus(merged.status);
        setMonth(merged.month);
        router.get('/attendance/corrections', merged, { preserveState: true, preserveScroll: true, replace: true, only: ['filters', 'counts'] });
    }

    function decide(id: string | undefined, action: 'approve' | 'reject' | 'cancel', element: HTMLElement) {
        const note = element.closest<HTMLElement>('[data-correction-card]')?.querySelector<HTMLInputElement>('[data-review-note]') ?? null;
        const text = note?.value.trim() ?? '';

        if (action === 'reject' && text === '') {
            note?.setAttribute('aria-invalid', 'true');
            note?.classList.add('border-destructive');
            note?.focus();

            return;
        }

        router.post(`/attendance/corrections/${id}/${action}`, { review_note: text }, { preserveScroll: true, onSuccess: reload });
    }

    function onAction(action: string, data: DOMStringMap, element: HTMLElement) {
        if (action === 'approve' || action === 'reject' || action === 'cancel') {
            decide(data.id, action, element);
        } else if (action === 'row-menu') {
            setMenu({ record: Number(data.record), rect: element.getBoundingClientRect() });
        }
    }

    return (
        <AccessShell
            title="Correction requests"
            description={
                pending
                    ? 'An approved request is applied through the normal correction path. The original punches stay in the history.'
                    : 'Approved, rejected and cancelled requests stay here with who decided and why.'
            }
            breadcrumbs={[{ label: 'HR' }, { label: 'Attendance', href: '/attendance' }, { label: 'Correction requests' }]}
        >
            <AttendanceNav current="corrections" />

            <div className="filter-panel flex flex-wrap items-center gap-2.5" role="group" aria-label="Request status">
                {PILLS.map((pill) => (
                    <button
                        key={pill.key}
                        type="button"
                        aria-pressed={status === pill.key}
                        onClick={() => show({ status: pill.key })}
                        className={cn(
                            'h-10 rounded-full px-5 text-sm font-semibold transition-colors outline-none focus-visible:ring-[3px] focus-visible:ring-ring/30',
                            status === pill.key ? 'bg-primary text-primary-foreground' : 'bg-muted text-foreground hover:bg-secondary hover:text-secondary-foreground',
                        )}
                    >
                        {pill.label} &middot; {counts[pill.key]}
                    </button>
                ))}
            </div>

            {pending ? (
                <YajraTable
                    key="cards"
                    ajaxUrl="/attendance/corrections/cards"
                    columns={cardColumns}
                    order={null}
                    variant="grid"
                    controls="paging"
                    pageLength={10}
                    itemsLabel="requests"
                    reloadKey={reloadKey}
                    onAction={onAction}
                    emptyMessage="No pending requests."
                />
            ) : (
                <YajraTable
                    key="table"
                    variant="table"
                    ajaxUrl="/attendance/corrections/data"
                    columns={tableColumns}
                    order={null}
                    pageLength={15}
                    itemsLabel="requests"
                    params={{ status, month }}
                    reloadKey={reloadKey}
                    onAction={onAction}
                    emptyMessage="No correction requests match."
                    searchPlaceholder="Search employee or reason"
                    toolbar={
                        <>
                            <Select value={status} onValueChange={(value) => show({ status: value as Status | 'all' })}>
                                <SelectTrigger size="sm" aria-label="Status" className="h-10 w-auto min-w-36 font-semibold">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">Status: All</SelectItem>
                                    <SelectItem value="approved">Status: Approved</SelectItem>
                                    <SelectItem value="rejected">Status: Rejected</SelectItem>
                                    <SelectItem value="cancelled">Status: Cancelled</SelectItem>
                                </SelectContent>
                            </Select>
                            <DateTimeField
                                id="corrections-month"
                                type="month"
                                look="chip"
                                value={month}
                                display={`Month: ${monthLabel(month)}`}
                                onChange={(value) => value !== '' && show({ month: value })}
                                className="w-auto min-w-40"
                            />
                        </>
                    }
                />
            )}

            {menu && (
                <RowActionMenu rect={menu.rect} onClose={() => setMenu(null)} className="w-48">
                    <DropdownMenuItem asChild>
                        <Link href={`/attendance/records/${menu.record}/edit`}>
                            <FilePenLine /> Open record
                        </Link>
                    </DropdownMenuItem>
                </RowActionMenu>
            )}
        </AccessShell>
    );
}
