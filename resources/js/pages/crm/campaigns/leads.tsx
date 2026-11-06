import { Head, Link, useForm } from '@inertiajs/react';
import {
    CheckCircle2,
    Clock,
    FileText,
    Flame,
    HelpCircle,
    UserCheck,
    XCircle,
    ShieldAlert,
    ArrowRight,
} from 'lucide-react';
import { useState, type ReactNode } from 'react';
import DetailHeader, { type DetailTab } from '../../../components/common/detail-header';
import FlashMessage from '../../../components/common/flash-message';
import { Badge } from '../../../components/shadcn/badge';
import { Button } from '../../../components/shadcn/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '../../../components/shadcn/dialog';
import { Textarea } from '../../../components/shadcn/textarea';
import AppLayout from '../../../layouts/app-layout';

type CampaignLeadItem = {
    id: number;
    campaign_id: number;
    lead_id: number;
    touch_type: string;
    member_status: string;
    sales_handoff_reason: string | null;
    handoff_reviewed_at: string | null;
    responded_at: string | null;
    lead: {
        id: number;
        number: string;
        first_name: string;
        last_name: string;
        company_name: string | null;
        email: string | null;
        phone: string | null;
        status: string;
        score_badge: string | null;
        numerical_score: number | null;
        handoff_status: string | null;
        handoff_reason: string | null;
    };
    contact?: { id: number; first_name: string; last_name: string; email: string };
    customer?: { id: number; number: string; party_type: string; organization?: { name: string }; contact?: { first_name: string; last_name: string } };
    handoff_reviewed_by?: { id: number; name: string };
};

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
    campaignLeads: {
        data: CampaignLeadItem[];
        links: { url: string | null; label: string; active: boolean }[];
        current_page: number;
        last_page: number;
        total: number;
    };
    statusCounts: Record<string, number>;
};

const handoffStatusTones: Record<string, { tone: string; label: string }> = {
    sent: { tone: 'bg-[#EEF3FA] text-[#5B6B86] border-[#D5DEEC]', label: 'Sent / Outreached' },
    responded: { tone: 'bg-[#E8F1FF] text-[#003F94] border-[#C9DAF4]', label: 'Engaged / Responded' },
    mql: { tone: 'bg-[#FFFBEB] text-[#92400E] border-[#FDE68A]', label: 'MQL (Marketing Qualified)' },
    sql_accepted: { tone: 'bg-[#ECFDF3] text-[#067647] border-[#ABEFC6]', label: 'SQL Accepted' },
    sql_rejected: { tone: 'bg-[#FEF3F2] text-[#B42318] border-[#FECDCA]', label: 'SQL Rejected' },
    converted: { tone: 'bg-[#EBF5FF] text-[#1E40AF] border-[#BFDBFE]', label: 'Converted Client' },
};

export default function CampaignLeads({ campaign, campaignLeads, statusCounts }: Props) {
    const [reviewModalLead, setReviewModalLead] = useState<CampaignLeadItem['lead'] | null>(null);
    const reviewForm = useForm({
        lead_id: '',
        decision: 'sql_accepted',
        reason: '',
    });

    function openReviewModal(lead: CampaignLeadItem['lead']) {
        setReviewModalLead(lead);
        reviewForm.setData({
            lead_id: String(lead.id),
            decision: lead.handoff_status || 'sql_accepted',
            reason: lead.handoff_reason || '',
        });
    }

    function submitReview(e: React.FormEvent) {
        e.preventDefault();
        reviewForm.post(`/crm/campaigns/${campaign.id}/review-handoff`, {
            onSuccess: () => {
                setReviewModalLead(null);
                reviewForm.reset();
            },
        });
    }

    const tabs: DetailTab[] = [
        { key: 'overview', label: 'Overview & Funnel', href: `/crm/campaigns/${campaign.id}` },
        { key: 'leads', label: 'Attributed Leads & Handoff', count: campaignLeads.total, href: `/crm/campaigns/${campaign.id}/leads` },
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
                badges={
                    <span className="rounded-md border border-[#BED6F7] bg-[#E2EEFD] px-2.5 py-0.5 text-xs font-semibold text-[#0057C6]">
                        {campaignLeads.total} Total Attributed Leads
                    </span>
                }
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

            {/* Attributed Leads Table */}
            <div className="overflow-hidden rounded-2xl border border-border bg-card shadow-xs">
                <div className="overflow-x-auto">
                    <table className="w-full min-w-[55rem] border-collapse text-left text-sm">
                        <thead className="border-b-2 border-[#0057C6]/25 bg-[#F3F8FE] text-left text-[11px] font-bold tracking-[0.06em] text-[#0A1F44] uppercase">
                            <tr>
                                <th className="px-5 py-3.5">Lead & Prospect</th>
                                <th className="px-4 py-3.5">Touch Role</th>
                                <th className="px-4 py-3.5">Lead Score</th>
                                <th className="px-4 py-3.5">Handoff Status</th>
                                <th className="px-4 py-3.5">Handoff Feedback / Reason</th>
                                <th className="px-5 py-3.5 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-border">
                            {campaignLeads.data.length === 0 ? (
                                <tr>
                                    <td colSpan={6} className="px-6 py-12 text-center text-muted-foreground text-xs">
                                        No leads have been attributed to this campaign yet.
                                    </td>
                                </tr>
                            ) : (
                                campaignLeads.data.map((item) => {
                                    const lead = item.lead;
                                    const handoffMeta = handoffStatusTones[item.member_status] || {
                                        tone: 'bg-secondary text-secondary-foreground border-border',
                                        label: item.member_status,
                                    };

                                    return (
                                        <tr key={item.id} className="hover:bg-[#F7FAFF] transition-colors">
                                            <td className="px-5 py-4">
                                                <div className="flex flex-col">
                                                    <Link
                                                        href={`/crm/leads/${lead.id}`}
                                                        className="font-bold text-[#0A1F44] hover:text-[#0057C6] transition-colors"
                                                    >
                                                        {lead.first_name} {lead.last_name}
                                                    </Link>
                                                    <span className="text-xs text-muted-foreground">
                                                        {lead.company_name ? `${lead.company_name} • ` : ''}
                                                        {lead.number}
                                                    </span>
                                                    {lead.email && <span className="text-[11px] text-muted-foreground">{lead.email}</span>}
                                                </div>
                                            </td>

                                            <td className="px-4 py-4">
                                                <span className="rounded-md bg-[#E2EEFD] px-2 py-0.5 text-xs font-semibold text-[#0057C6] uppercase">
                                                    {item.touch_type.replace('_', ' ')}
                                                </span>
                                            </td>

                                            <td className="px-4 py-4">
                                                {lead.numerical_score !== null ? (
                                                    <div className="inline-flex items-center gap-1.5">
                                                        <Flame className={`size-3.5 ${
                                                            lead.score_badge === 'hot'
                                                                ? 'text-destructive'
                                                                : lead.score_badge === 'warm'
                                                                ? 'text-[#F59E0B]'
                                                                : 'text-muted-foreground'
                                                        }`} />
                                                        <span className="font-bold text-foreground text-xs">
                                                            {lead.numerical_score}
                                                        </span>
                                                        <span className="text-[10px] uppercase font-semibold text-muted-foreground">
                                                            ({lead.score_badge || 'cold'})
                                                        </span>
                                                    </div>
                                                ) : (
                                                    <span className="text-xs text-muted-foreground">Unscored</span>
                                                )}
                                            </td>

                                            <td className="px-4 py-4">
                                                <span className={`inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 text-xs font-semibold ${handoffMeta.tone}`}>
                                                    <span className="size-1.5 rounded-full bg-current" />
                                                    {handoffMeta.label}
                                                </span>
                                            </td>

                                            <td className="px-4 py-4 max-w-xs text-xs">
                                                {item.sales_handoff_reason ? (
                                                    <p className="text-foreground italic line-clamp-2">
                                                        "{item.sales_handoff_reason}"
                                                    </p>
                                                ) : (
                                                    <span className="text-muted-foreground">—</span>
                                                )}
                                                {item.handoff_reviewed_by && (
                                                    <p className="text-[10px] text-muted-foreground mt-0.5">
                                                        By {item.handoff_reviewed_by.name}
                                                    </p>
                                                )}
                                            </td>

                                            <td className="px-5 py-4 text-right">
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    onClick={() => openReviewModal(lead)}
                                                    className="rounded-xl border-[#BED6F7] bg-white text-[#0057C6] hover:bg-[#EEF4FB] text-xs font-semibold"
                                                >
                                                    Review Handoff
                                                </Button>
                                            </td>
                                        </tr>
                                    );
                                })
                            )}
                        </tbody>
                    </table>
                </div>

                {/* Pagination */}
                {campaignLeads.last_page > 1 && (
                    <div className="flex items-center justify-between border-t border-border px-6 py-3 bg-[#F8FAFD]">
                        <span className="text-xs text-muted-foreground">
                            Showing page {campaignLeads.current_page} of {campaignLeads.last_page} ({campaignLeads.total} total)
                        </span>
                        <div className="flex gap-1">
                            {campaignLeads.links.map((link, idx) => (
                                <Link
                                    key={idx}
                                    href={link.url || '#'}
                                    preserveScroll
                                    className={`px-3 py-1 text-xs rounded-lg border transition ${
                                        link.active
                                            ? 'bg-primary text-white border-primary font-bold'
                                            : !link.url
                                            ? 'opacity-40 pointer-events-none border-transparent text-muted-foreground'
                                            : 'bg-white hover:bg-muted text-foreground border-border'
                                    }`}
                                    dangerouslySetInnerHTML={{ __html: link.label }}
                                />
                            ))}
                        </div>
                    </div>
                )}
            </div>

            {/* Review Sales Handoff Modal */}
            <Dialog open={reviewModalLead !== null} onOpenChange={(open) => !open && setReviewModalLead(null)}>
                <DialogContent className="sm:max-w-md rounded-2xl bg-white p-6">
                    <form onSubmit={submitReview} className="space-y-4">
                        <DialogHeader>
                            <DialogTitle className="text-base font-bold text-[#0A1F44]">
                                Review Sales Handoff Decision
                            </DialogTitle>
                            <DialogDescription className="text-xs text-muted-foreground">
                                For Lead {reviewModalLead?.number}: {reviewModalLead?.first_name} {reviewModalLead?.last_name}.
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

