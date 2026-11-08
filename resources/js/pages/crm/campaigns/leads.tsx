import { Head, useForm } from '@inertiajs/react';
import { ChevronDown, Download, X } from 'lucide-react';
import { useCallback, useState, type ReactNode } from 'react';
import DetailHeader, { type DetailTab } from '../../../components/common/detail-header';
import { FilterSelect } from '../../../components/common/filter-select';
import FlashMessage from '../../../components/common/flash-message';
import YajraTable, { type YajraColumn } from '../../../components/common/yajra-table';
import { Button } from '../../../components/shadcn/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '../../../components/shadcn/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '../../../components/shadcn/dropdown-menu';
import { Textarea } from '../../../components/shadcn/textarea';
import AppLayout from '../../../layouts/app-layout';

type Props = {
    campaign: {
        id: number;
        number: string;
        name: string;
        status: string;
        type: string;
        channel: string | null;
        owner?: { id: number; name: string };
    };
    statusCounts: Record<string, number>;
};

type ReviewLeadState = {
    id: number;
    number: string;
    first_name: string;
    last_name: string;
    handoff_status: string | null;
    handoff_reason: string | null;
};

const columns: YajraColumn[] = [
    { data: 'lead', title: 'Lead & Prospect' },
    { data: 'touch_type', title: 'Touch Role', orderable: true },
    { data: 'score', title: 'Lead Score', searchable: false, orderable: false },
    { data: 'status', title: 'Handoff Status', orderable: true },
    { data: 'reason', title: 'Handoff Feedback / Reason', searchable: false, orderable: false },
    { data: 'actions', title: 'Actions', searchable: false, orderable: false, className: 'text-right' },
];

const memberStatusOptions = [
    { value: 'sent', label: 'Sent / Outreached' },
    { value: 'responded', label: 'Engaged / Responded' },
    { value: 'mql', label: 'MQL (Marketing Qualified)' },
    { value: 'sql_accepted', label: 'SQL Accepted' },
    { value: 'sql_rejected', label: 'SQL Rejected' },
    { value: 'converted', label: 'Converted Client' },
];

const touchTypeOptions = [
    { value: 'first_touch', label: 'First Touch' },
    { value: 'last_touch', label: 'Last Touch' },
    { value: 'nurture_touch', label: 'Nurture Touch' },
    { value: 'conversion_touch', label: 'Conversion Touch' },
];

export default function CampaignLeads({ campaign, statusCounts }: Props) {
    const [reviewModalLead, setReviewModalLead] = useState<ReviewLeadState | null>(null);
    const [memberStatus, setMemberStatus] = useState('');
    const [touchType, setTouchType] = useState('');
    const [reloadKey, setReloadKey] = useState(0);

    const reviewForm = useForm({
        lead_id: '',
        decision: 'sql_accepted',
        reason: '',
    });

    const params: Record<string, string> = {};
    if (memberStatus) params.member_status = memberStatus;
    if (touchType) params.touch_type = touchType;

    const hasActiveFilters = Boolean(memberStatus || touchType);

    function clearFilters() {
        setMemberStatus('');
        setTouchType('');
    }

    function handleExport(format: 'csv' | 'xlsx') {
        const searchInput = document.querySelector<HTMLInputElement>('.dataTables_filter input, input[type="search"]');
        const currentSearch = searchInput?.value || '';

        const exportParams = new URLSearchParams({
            format,
            ...(memberStatus ? { member_status: memberStatus } : {}),
            ...(touchType ? { touch_type: touchType } : {}),
            ...(currentSearch ? { search: currentSearch } : {}),
        });

        window.location.href = `/crm/campaigns/${campaign.id}/leads/export?${exportParams.toString()}`;
    }

    const onAction = useCallback((action: string, data: DOMStringMap) => {
        if (action === 'review-handoff') {
            const leadId = Number(data.leadId);
            setReviewModalLead({
                id: leadId,
                number: data.leadNumber || '',
                first_name: data.leadName || '',
                last_name: '',
                handoff_status: data.handoffStatus || null,
                handoff_reason: data.handoffReason || null,
            });
            reviewForm.setData({
                lead_id: String(leadId),
                decision: data.handoffStatus || 'sql_accepted',
                reason: data.handoffReason || '',
            });
        }
    }, [reviewForm]);

    function submitReview(e: React.FormEvent) {
        e.preventDefault();
        reviewForm.post(`/crm/campaigns/${campaign.id}/review-handoff`, {
            preserveScroll: true,
            onSuccess: () => {
                setReviewModalLead(null);
                reviewForm.reset();
                setReloadKey((k) => k + 1);
            },
        });
    }

    const leadToolbar = (
        <div className="flex flex-wrap items-center gap-2">
            <FilterSelect label="Status" value={memberStatus} onChange={setMemberStatus} options={memberStatusOptions} />
            <FilterSelect label="Touch" value={touchType} onChange={setTouchType} options={touchTypeOptions} />

            {hasActiveFilters && (
                <Button variant="ghost" size="sm" onClick={clearFilters} className="h-9 rounded-lg text-xs text-muted-foreground hover:text-foreground">
                    <X className="mr-1 size-3.5" /> Clear
                </Button>
            )}

            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <Button variant="outline" size="sm" className="h-9 rounded-lg text-xs font-semibold">
                        <Download className="mr-1 size-3.5" />
                        Export
                        <ChevronDown className="ml-1 size-3 opacity-60" />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" className="w-48">
                    <DropdownMenuItem onClick={() => handleExport('csv')}>
                        Export CSV
                    </DropdownMenuItem>
                    <DropdownMenuItem onClick={() => handleExport('xlsx')}>
                        Export Excel
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </div>
    );

    const tabs: DetailTab[] = [
        { key: 'overview', label: 'Overview & Funnel', href: `/crm/campaigns/${campaign.id}` },
        { key: 'leads', label: 'Attributed Leads & Handoff', href: `/crm/campaigns/${campaign.id}/leads` },
    ];

    return (
        <div className="w-full space-y-6">
            <Head title={`Attributed Leads — ${campaign.name}`} />

            <DetailHeader
                breadcrumbs={[
                    { label: 'CRM' },
                    { label: 'Campaigns', href: '/crm/campaigns' },
                    { label: campaign.number, href: `/crm/campaigns/${campaign.id}` },
                    { label: 'Attributed Leads' },
                ]}
                avatar="CMP"
                title={campaign.name}
                meta={
                    <span>
                        Owner: <strong className="text-foreground">{campaign.owner?.name ?? 'Unassigned'}</strong>
                        {campaign.channel && ` • Channel: ${campaign.channel}`}
                    </span>
                }
                tabs={tabs}
                activeTab="leads"
            />

            <FlashMessage />

            {/* Handoff Status Summary Strip */}
            <div className="grid grid-cols-2 gap-3 sm:grid-cols-5">
                <div className="rounded-2xl border border-border bg-card p-4 shadow-xs text-center">
                    <p className="text-[11px] font-bold uppercase tracking-wider text-muted-foreground">Engaged</p>
                    <p className="mt-1 text-2xl font-black text-foreground">{statusCounts['responded'] ?? 0}</p>
                </div>
                <div className="rounded-2xl border border-[#FDE68A] bg-[#FFFBEB] p-4 shadow-xs text-center">
                    <p className="text-[11px] font-bold uppercase tracking-wider text-[#92400E]">MQLs</p>
                    <p className="mt-1 text-2xl font-black text-[#78350F]">{statusCounts['mql'] ?? 0}</p>
                </div>
                <div className="rounded-2xl border border-[#ABEFC6] bg-[#ECFDF3] p-4 shadow-xs text-center">
                    <p className="text-[11px] font-bold uppercase tracking-wider text-[#067647]">SQL Accepted</p>
                    <p className="mt-1 text-2xl font-black text-[#05603A]">{statusCounts['sql_accepted'] ?? 0}</p>
                </div>
                <div className="rounded-2xl border border-[#FECDCA] bg-[#FEF3F2] p-4 shadow-xs text-center">
                    <p className="text-[11px] font-bold uppercase tracking-wider text-[#B42318]">SQL Rejected</p>
                    <p className="mt-1 text-2xl font-black text-[#912018]">{statusCounts['sql_rejected'] ?? 0}</p>
                </div>
                <div className="rounded-2xl border border-[#BFDBFE] bg-[#EBF5FF] p-4 shadow-xs text-center col-span-2 sm:col-span-1">
                    <p className="text-[11px] font-bold uppercase tracking-wider text-[#1E40AF]">Converted</p>
                    <p className="mt-1 text-2xl font-black text-[#1E3A8A]">{statusCounts['converted'] ?? 0}</p>
                </div>
            </div>

            <YajraTable
                ajaxUrl={`/crm/campaigns/${campaign.id}/leads/data`}
                columns={columns}
                order={null}
                params={params}
                reloadKey={reloadKey}
                toolbar={leadToolbar}
                variant="table"
                itemsLabel="attributed leads"
                searchPlaceholder="Search leads by name, company, email..."
                emptyMessage="No attributed leads found for this campaign."
                onAction={onAction}
            />

            {/* Review Sales Handoff Modal */}
            <Dialog open={reviewModalLead !== null} onOpenChange={(open) => !open && setReviewModalLead(null)}>
                <DialogContent className="sm:max-w-md rounded-2xl bg-white p-6">
                    <form onSubmit={submitReview} className="space-y-4">
                        <DialogHeader>
                            <DialogTitle className="text-base font-bold text-[#0A1F44]">
                                Review Sales Handoff Decision
                            </DialogTitle>
                            <DialogDescription className="text-xs text-muted-foreground">
                                For Lead {reviewModalLead?.number}: {reviewModalLead?.first_name}.
                                Marketing and sales alignment requires feedback on qualification quality.
                            </DialogDescription>
                        </DialogHeader>

                        <div className="space-y-2">
                            <label className="text-xs font-semibold text-foreground">
                                Handoff Decision *
                            </label>
                            <div className="grid grid-cols-3 gap-2">
                                {[
                                    { value: 'mql', label: 'MQL', desc: 'Marketing Qualified' },
                                    { value: 'sql_accepted', label: 'SQL Accepted', desc: 'Sales Accepted' },
                                    { value: 'sql_rejected', label: 'SQL Rejected', desc: 'Disqualified' },
                                ].map((item) => (
                                    <button
                                        key={item.value}
                                        type="button"
                                        onClick={() => reviewForm.setData('decision', item.value)}
                                        className={`rounded-xl border p-2.5 text-center transition ${
                                            reviewForm.data.decision === item.value
                                                ? item.value === 'sql_rejected'
                                                    ? 'border-destructive bg-destructive/10 text-destructive font-bold'
                                                    : 'border-primary bg-primary/10 text-primary font-bold'
                                                : 'border-border bg-card hover:bg-muted text-muted-foreground'
                                        }`}
                                    >
                                        <p className="text-xs">{item.label}</p>
                                    </button>
                                ))}
                            </div>
                        </div>

                        <div className="space-y-1.5">
                            <label htmlFor="reason" className="text-xs font-semibold text-foreground">
                                Reason / Sales Feedback {reviewForm.data.decision === 'sql_rejected' && <span className="text-destructive">*</span>}
                            </label>
                            <Textarea
                                id="reason"
                                required={reviewForm.data.decision === 'sql_rejected'}
                                placeholder={
                                    reviewForm.data.decision === 'sql_rejected'
                                        ? 'Required: Explain why this lead is rejected (e.g. no budget, wrong ICP, false inquiry)...'
                                        : 'Optional qualification feedback from sales rep...'
                                }
                                value={reviewForm.data.reason}
                                onChange={(e) => reviewForm.setData('reason', e.target.value)}
                                rows={3}
                                className="rounded-xl"
                            />
                            {reviewForm.errors.reason && (
                                <p className="text-xs text-destructive">{reviewForm.errors.reason}</p>
                            )}
                        </div>

                        <DialogFooter className="pt-2">
                            <Button type="button" variant="outline" onClick={() => setReviewModalLead(null)} className="rounded-xl">
                                Cancel
                            </Button>
                            <Button
                                type="submit"
                                disabled={reviewForm.processing}
                                className="rounded-xl bg-primary text-white"
                            >
                                Save Handoff Review
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </div>
    );
}

CampaignLeads.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
