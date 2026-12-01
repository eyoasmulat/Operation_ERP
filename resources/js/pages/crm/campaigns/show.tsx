import { Head, Link, useForm } from '@inertiajs/react';
import {
    Activity,
    DollarSign,
    Edit3,
    Layers,
    Link as LinkIcon,
    Megaphone,
    Plus,
    Target,
    TrendingUp,
    Users,
    CheckCircle2,
    XCircle,
} from 'lucide-react';
import { useState, type ReactNode } from 'react';
import DetailHeader, { type DetailTab } from '../../../components/common/detail-header';
import FlashMessage from '../../../components/common/flash-message';
import { SearchableSelect } from '../../../components/common/searchable-select';
import { Badge } from '../../../components/shadcn/badge';
import { Button } from '../../../components/shadcn/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '../../../components/shadcn/dialog';
import { Input } from '../../../components/shadcn/input';
import AppLayout from '../../../layouts/app-layout';

type CampaignData = {
    id: number;
    number: string;
    name: string;
    code: string | null;
    type: string;
    channel: string | null;
    objective: string | null;
    status: string;
    currency: string;
    planned_budget: string | number;
    actual_spend: string | number;
    start_date: string | null;
    end_date: string | null;
    target_audience_summary: string | null;
    owner?: { id: number; name: string };
    assigned_to?: { id: number; name: string };
    project?: { id: number; name: string };
    target_segment?: { id: number; name: string };
};

type FunnelMetrics = {
    budget: number;
    spend: number;
    budget_variance: number;
    first_touch_leads: number;
    last_touch_leads: number;
    total_leads: number;
    mql_count: number;
    sql_accepted_count: number;
    sql_rejected_count: number;
    converted_count: number;
    qualified_leads: number;
    opportunities_count: number;
    wins_count: number;
    won_revenue_by_currency: Record<string, number>;
    cpl: number | null;
    cpql: number | null;
};

type Touch = {
    id: number;
    touch_role: string;
    touch_channel: string | null;
    utm_source: string | null;
    utm_medium: string | null;
    utm_campaign: string | null;
    touched_at: string;
    lead?: { id: number; number: string; first_name: string; last_name: string; email: string };
};

type Props = {
    campaign: CampaignData;
    funnel: FunnelMetrics;
    recentTouches: Touch[];
    availableLeads?: Array<{ id: number; name: string; sublabel?: string | null }>;
};

const statusTone: Record<string, string> = {
    draft: 'bg-[#EEF3FA] text-[#5B6B86] border-[#D5DEEC]',
    planned: 'bg-[#E8F1FF] text-[#003F94] border-[#C9DAF4]',
    active: 'bg-[#ECFDF3] text-[#067647] border-[#ABEFC6]',
    paused: 'bg-[#FFF1CF] text-[#6B4200] border-[#FDE68A]',
    completed: 'bg-[#EBF5FF] text-[#1E40AF] border-[#BFDBFE]',
    cancelled: 'bg-[#FEF3F2] text-[#B42318] border-[#FECDCA]',
};

export default function CampaignShow({ campaign, funnel, recentTouches = [], availableLeads = [] }: Props) {
    const [attachOpen, setAttachOpen] = useState(false);
    const attachForm = useForm({
        lead_id: '',
        touch_type: 'first_touch',
        touch_channel: campaign.channel || '',
    });

    function handleAttachLead(e: React.FormEvent) {
        e.preventDefault();
        attachForm.post(`/crm/campaigns/${campaign.id}/attach-lead`, {
            onSuccess: () => {
                setAttachOpen(false);
                attachForm.reset();
            },
        });
    }

    const tabs: DetailTab[] = [
        { key: 'overview', label: 'Overview & Funnel', href: `/crm/campaigns/${campaign.id}` },
        { key: 'leads', label: 'Attributed Leads & Handoff', count: funnel.total_leads, href: `/crm/campaigns/${campaign.id}/leads` },
    ];

    const budgetPercent = funnel.budget > 0 ? Math.min(100, Math.round((funnel.spend / funnel.budget) * 100)) : 0;

    return (
        <div className="w-full space-y-6">
            <Head title={`${campaign.name} (${campaign.number})`} />

            <DetailHeader
                breadcrumbs={[
                    { label: 'CRM' },
                    { label: 'Campaigns', href: '/crm/campaigns' },
                    { label: campaign.number },
                ]}
                avatar="CMP"
                title={campaign.name}
                badges={
                    <div className="flex flex-wrap items-center gap-2">
                        <span className={`inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 text-xs font-semibold ${statusTone[campaign.status] || 'bg-secondary'}`}>
                            <span className="size-1.5 rounded-full bg-current" />
                            {campaign.status}
                        </span>
                        <span className="rounded-md border border-[#C9DAF4] bg-[#E8F1FF] px-2 py-0.5 text-xs font-medium text-[#003F94]">
                            {campaign.type}
                        </span>
                        {campaign.code && (
                            <span className="font-mono text-xs text-[#5B6B86]">
                                Code: {campaign.code}
                            </span>
                        )}
                    </div>
                }
                meta={
                    <span>
                        Owner: <strong className="text-foreground">{campaign.owner?.name ?? 'Unassigned'}</strong>
                        {campaign.channel && ` • Channel: ${campaign.channel}`}
                        {campaign.start_date && ` • ${campaign.start_date} ${campaign.end_date ? `to ${campaign.end_date}` : ''}`}
                    </span>
                }
                actions={
                    <div className="flex items-center gap-2">
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() => setAttachOpen(true)}
                            className="rounded-xl border-[#C8DCF8] bg-white text-[#0A1F44] hover:bg-[#EEF4FB]"
                        >
                            <LinkIcon className="mr-1.5 size-4 text-[#0057C6]" />
                            Attach Lead
                        </Button>
                        <Button asChild size="sm" className="rounded-xl bg-[linear-gradient(135deg,#0057C6_0%,#1E88E5_100%)] text-white shadow-glow">
                            <Link href={`/crm/campaigns/${campaign.id}/edit`}>
                                <Edit3 className="mr-1.5 size-4" />
                                Edit
                            </Link>
                        </Button>
                    </div>
                }
                tabs={tabs}
                activeTab="overview"
            />

            <FlashMessage />

            {/* Campaign Funnel Overview */}
            <div className="grid grid-cols-1 gap-5 lg:grid-cols-3">
                {/* 1. Spend & Budget Card */}
                <div className="rounded-2xl border border-border bg-card p-6 shadow-xs">
                    <div className="flex items-center justify-between border-b border-border pb-3">
                        <h3 className="font-bold text-[#0A1F44] flex items-center gap-2">
                            <DollarSign className="size-4 text-[#0057C6]" />
                            Spend & Budget
                        </h3>
                        <span className="font-semibold text-xs text-muted-foreground uppercase">{campaign.currency}</span>
                    </div>

                    <div className="mt-4 space-y-4">
                        <div className="flex items-baseline justify-between">
                            <div>
                                <p className="text-xs text-muted-foreground uppercase tracking-wider font-semibold">Actual Spend</p>
                                <p className="text-2xl font-black text-foreground">
                                    {campaign.currency} {funnel.spend.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}
                                </p>
                            </div>
                            <div className="text-right">
                                <p className="text-xs text-muted-foreground uppercase tracking-wider font-semibold">Planned Budget</p>
                                <p className="text-lg font-bold text-muted-foreground">
                                    {campaign.currency} {funnel.budget.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}
                                </p>
                            </div>
                        </div>

                        {/* Progress Bar */}
                        <div className="space-y-1.5">
                            <div className="flex justify-between text-xs font-semibold">
                                <span className="text-[#0A1F44]">Budget Consumption</span>
                                <span className={budgetPercent > 90 ? 'text-destructive' : 'text-[#0057C6]'}>{budgetPercent}%</span>
                            </div>
                            <div className="h-2 w-full overflow-hidden rounded-full bg-[#E2EEFD]">
                                <div
                                    className={`h-full transition-all duration-300 ${
                                        budgetPercent > 100
                                            ? 'bg-destructive'
                                            : 'bg-gradient-to-r from-[#0057C6] to-[#38BDF8]'
                                    }`}
                                    style={{ width: `${Math.min(100, budgetPercent)}%` }}
                                />
                            </div>
                        </div>

                        <div className="grid grid-cols-2 gap-3 pt-2 text-xs">
                            <div className="rounded-xl border border-[#BED6F7] bg-[#F5F8FD] p-3 text-center">
                                <p className="text-muted-foreground font-medium">Cost / Lead (CPL)</p>
                                <p className="mt-1 text-base font-bold text-[#0A1F44]">
                                    {funnel.cpl !== null ? `${campaign.currency} ${funnel.cpl}` : '—'}
                                </p>
                            </div>
                            <div className="rounded-xl border border-[#BED6F7] bg-[#F5F8FD] p-3 text-center">
                                <p className="text-muted-foreground font-medium">Cost / Qual (CPQL)</p>
                                <p className="mt-1 text-base font-bold text-[#0A1F44]">
                                    {funnel.cpql !== null ? `${campaign.currency} ${funnel.cpql}` : '—'}
                                </p>
                            </div>
                        </div>
                    </div>
                </div>

                {/* 2. Attribution Pipeline Funnel Card */}
                <div className="rounded-2xl border border-border bg-card p-6 shadow-xs lg:col-span-2">
                    <div className="flex items-center justify-between border-b border-border pb-3">
                        <h3 className="font-bold text-[#0A1F44] flex items-center gap-2">
                            <TrendingUp className="size-4 text-[#0057C6]" />
                            Marketing-to-Sales Funnel & Conversions
                        </h3>
                        <Link
                            href={`/crm/campaigns/${campaign.id}/leads`}
                            className="text-xs font-semibold text-[#0057C6] hover:underline"
                        >
                            View Attributed Leads ({funnel.total_leads}) &rarr;
                        </Link>
                    </div>

                    <div className="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
                        <div className="rounded-xl border border-border bg-[#F8FAFD] p-3.5 text-center">
                            <p className="text-[11px] font-bold uppercase tracking-wider text-muted-foreground">Total Leads</p>
                            <p className="mt-1 text-2xl font-black text-foreground">{funnel.total_leads}</p>
                            <p className="mt-0.5 text-[11px] text-muted-foreground">
                                {funnel.first_touch_leads} 1st • {funnel.last_touch_leads} last
                            </p>
                        </div>

                        <div className="rounded-xl border border-[#FDE68A] bg-[#FFFBEB] p-3.5 text-center">
                            <p className="text-[11px] font-bold uppercase tracking-wider text-[#92400E]">MQLs</p>
                            <p className="mt-1 text-2xl font-black text-[#78350F]">{funnel.mql_count}</p>
                            <p className="mt-0.5 text-[11px] text-[#92400E]">Marketing Qualified</p>
                        </div>

                        <div className="rounded-xl border border-[#ABEFC6] bg-[#ECFDF3] p-3.5 text-center">
                            <p className="text-[11px] font-bold uppercase tracking-wider text-[#067647]">SQL Accepted</p>
                            <p className="mt-1 text-2xl font-black text-[#05603A]">{funnel.sql_accepted_count}</p>
                            <p className="mt-0.5 text-[11px] text-[#067647]">Sales Qualified</p>
                        </div>

                        <div className="rounded-xl border border-[#FECDCA] bg-[#FEF3F2] p-3.5 text-center">
                            <p className="text-[11px] font-bold uppercase tracking-wider text-[#B42318]">SQL Rejected</p>
                            <p className="mt-1 text-2xl font-black text-[#912018]">{funnel.sql_rejected_count}</p>
                            <p className="mt-0.5 text-[11px] text-[#B42318]">Feedback recorded</p>
                        </div>
                    </div>

                    {/* Downstream Commercial Outcomes */}
                    <div className="mt-5 rounded-xl border border-[#BED6F7] bg-[#F5F8FD] p-4">
                        <div className="flex flex-wrap items-center justify-between gap-4">
                            <div>
                                <p className="text-xs font-semibold text-muted-foreground uppercase tracking-wider">
                                    Commercial Pipeline Attributed
                                </p>
                                <p className="mt-1 text-sm text-foreground">
                                    <strong className="text-base text-[#0A1F44]">{funnel.opportunities_count}</strong> Opportunities Created •{' '}
                                    <strong className="text-base text-[#067647]">{funnel.wins_count}</strong> Deals Won
                                </p>
                            </div>
                            <div className="text-right">
                                <p className="text-xs font-semibold text-muted-foreground uppercase tracking-wider">
                                    Attributed Won Revenue
                                </p>
                                <div className="mt-1 flex flex-wrap justify-end gap-2">
                                    {Object.keys(funnel.won_revenue_by_currency).length === 0 ? (
                                        <span className="text-sm font-semibold text-muted-foreground">{campaign.currency} 0.00</span>
                                    ) : (
                                        Object.entries(funnel.won_revenue_by_currency).map(([curr, rev]) => (
                                            <span key={curr} className="text-base font-black text-[#0057C6]">
                                                {rev.toLocaleString('en-US', { minimumFractionDigits: 2 })} {curr}
                                            </span>
                                        ))
                                    )}
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {/* Campaign Strategic Details */}
            <div className="grid grid-cols-1 gap-5 lg:grid-cols-3">
                <div className="rounded-2xl border border-border bg-card p-6 shadow-xs lg:col-span-2 space-y-4">
                    <h3 className="font-bold text-[#0A1F44] flex items-center gap-2 border-b border-border pb-3">
                        <Target className="size-4 text-[#0057C6]" />
                        Strategic Objective & Audience Targeting
                    </h3>

                    <div>
                        <h4 className="text-xs font-bold uppercase tracking-wider text-muted-foreground">Objective</h4>
                        <p className="mt-1 text-sm text-foreground leading-relaxed whitespace-pre-wrap">
                            {campaign.objective || 'No objective specified for this campaign.'}
                        </p>
                    </div>

                    <div className="border-t border-border pt-3">
                        <h4 className="text-xs font-bold uppercase tracking-wider text-muted-foreground">Target Audience Profile</h4>
                        <p className="mt-1 text-sm text-foreground leading-relaxed whitespace-pre-wrap">
                            {campaign.target_audience_summary || 'No audience summary specified.'}
                        </p>
                        {campaign.target_segment && (
                            <div className="mt-2 flex items-center gap-2">
                                <span className="text-xs text-muted-foreground">Connected Audience Segment:</span>
                                <Link
                                    href={`/crm/segments`}
                                    className="inline-flex items-center gap-1 rounded-md bg-[#E2EEFD] px-2 py-0.5 text-xs font-semibold text-[#0057C6] hover:underline"
                                >
                                    <Layers className="size-3" />
                                    {campaign.target_segment.name}
                                </Link>
                            </div>
                        )}
                    </div>
                </div>

                {/* Operations & Metadata */}
                <div className="rounded-2xl border border-border bg-card p-6 shadow-xs space-y-3.5">
                    <h3 className="font-bold text-[#0A1F44] border-b border-border pb-3">Operational Meta</h3>

                    <div className="flex justify-between text-sm border-b border-border/60 pb-2">
                        <span className="text-muted-foreground">Campaign Number</span>
                        <span className="font-mono font-medium text-foreground">{campaign.number}</span>
                    </div>

                    <div className="flex justify-between text-sm border-b border-border/60 pb-2">
                        <span className="text-muted-foreground">Tracking Code</span>
                        <span className="font-mono text-xs font-bold text-[#0057C6]">{campaign.code || 'None'}</span>
                    </div>

                    <div className="flex justify-between text-sm border-b border-border/60 pb-2">
                        <span className="text-muted-foreground">Host Project Link</span>
                        <span className="font-medium text-foreground">{campaign.project?.name ?? 'None'}</span>
                    </div>

                    <div className="flex justify-between text-sm border-b border-border/60 pb-2">
                        <span className="text-muted-foreground">Owner</span>
                        <span className="font-medium text-foreground">{campaign.owner?.name ?? 'Unassigned'}</span>
                    </div>

                    <div className="flex justify-between text-sm">
                        <span className="text-muted-foreground">Secondary Assignee</span>
                        <span className="font-medium text-foreground">{campaign.assigned_to?.name ?? 'None'}</span>
                    </div>
                </div>
            </div>

            {/* Recent Attribution Touches (Append-Only Log) */}
            <div className="rounded-2xl border border-border bg-card shadow-xs">
                <div className="flex items-center justify-between border-b border-border px-6 py-4 bg-[#F8FAFD]">
                    <div>
                        <h3 className="font-bold text-[#0A1F44] flex items-center gap-2">
                            <Activity className="size-4 text-[#0057C6]" />
                            Recent Attribution Touches (Append-Only History)
                        </h3>
                        <p className="text-xs text-muted-foreground mt-0.5">
                            Audit trail of prospect interactions credited to this campaign.
                        </p>
                    </div>
                </div>

                <div className="overflow-x-auto">
                    <table className="w-full text-left text-sm">
                        <thead className="border-b-2 border-[#0057C6]/25 bg-[#F3F8FE] text-left text-[11px] font-bold tracking-[0.06em] text-[#0A1F44] uppercase">
                            <tr>
                                <th className="px-5 py-3">Lead</th>
                                <th className="px-4 py-3">Role</th>
                                <th className="px-4 py-3">Channel</th>
                                <th className="px-4 py-3">UTM Campaign</th>
                                <th className="px-4 py-3">UTM Source / Medium</th>
                                <th className="px-5 py-3 text-right">Timestamp</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-border">
                            {recentTouches.length === 0 ? (
                                <tr>
                                    <td colSpan={6} className="px-6 py-8 text-center text-muted-foreground text-xs">
                                        No attribution touches recorded yet for this campaign.
                                    </td>
                                </tr>
                            ) : (
                                recentTouches.map((t) => (
                                    <tr key={t.id} className="hover:bg-[#F7FAFF] transition-colors text-xs">
                                        <td className="px-5 py-3 font-semibold text-foreground">
                                            {t.lead ? (
                                                <Link href={`/crm/leads/${t.lead.id}`} className="text-[#0057C6] hover:underline">
                                                    {t.lead.first_name} {t.lead.last_name} ({t.lead.number})
                                                </Link>
                                            ) : (
                                                'Unknown Lead'
                                            )}
                                        </td>
                                        <td className="px-4 py-3">
                                            <span className="rounded bg-secondary px-2 py-0.5 font-medium uppercase text-[10px]">
                                                {t.touch_role}
                                            </span>
                                        </td>
                                        <td className="px-4 py-3 text-muted-foreground">{t.touch_channel || 'Direct'}</td>
                                        <td className="px-4 py-3 font-mono text-[11px] text-muted-foreground">{t.utm_campaign || '—'}</td>
                                        <td className="px-4 py-3 text-muted-foreground">
                                            {t.utm_source ? `${t.utm_source} / ${t.utm_medium || 'cpc'}` : '—'}
                                        </td>
                                        <td className="px-5 py-3 text-right text-muted-foreground">{t.touched_at}</td>
                                    </tr>
                                ))
                            )}
                        </tbody>
                    </table>
                </div>
            </div>

            {/* Attach Lead Dialog */}
            <Dialog open={attachOpen} onOpenChange={setAttachOpen}>
                <DialogContent className="sm:max-w-md rounded-2xl bg-white p-6">
                    <form onSubmit={handleAttachLead} className="space-y-4">
                        <DialogHeader>
                            <DialogTitle className="text-base font-bold text-[#0A1F44]">Link Lead to Campaign</DialogTitle>
                            <DialogDescription className="text-xs text-muted-foreground">
                                Attributing a touch credits this campaign for the interaction. First touch will remain immutable.
                            </DialogDescription>
                        </DialogHeader>

                        <div className="space-y-2">
                            <label htmlFor="attach_lead_id" className="text-xs font-semibold text-foreground">
                                Lead *
                            </label>
                            <SearchableSelect
                                id="attach_lead_id"
                                options={availableLeads.map((lead) => ({
                                    value: String(lead.id),
                                    label: lead.name,
                                    sublabel: lead.sublabel ?? undefined,
                                }))}
                                value={attachForm.data.lead_id}
                                onChange={(val) => attachForm.setData('lead_id', val)}
                                placeholder="Select a lead…"
                                searchPlaceholder="Search by name, company, or number…"
                                hasError={Boolean(attachForm.errors.lead_id)}
                            />
                            {attachForm.errors.lead_id && (
                                <p className="text-xs text-destructive">{attachForm.errors.lead_id}</p>
                            )}
                        </div>

                        <div className="space-y-2">
                            <label htmlFor="touch_type" className="text-xs font-semibold text-foreground">
                                Touch Role
                            </label>
                            <select
                                id="touch_type"
                                value={attachForm.data.touch_type}
                                onChange={(e) => attachForm.setData('touch_type', e.target.value)}
                                className="h-10 w-full rounded-xl border border-input bg-card px-3 text-xs"
                            >
                                <option value="first_touch">First Touch (Inbound origin)</option>
                                <option value="nurture_touch">Nurture Touch (Mid-funnel)</option>
                                <option value="last_touch">Last Touch (Prior to opportunity)</option>
                            </select>
                        </div>

                        <div className="space-y-2">
                            <label htmlFor="touch_channel" className="text-xs font-semibold text-foreground">
                                Interaction Channel
                            </label>
                            <Input
                                id="touch_channel"
                                placeholder="e.g. Email Click, Event Booth, Webinar Attendance"
                                value={attachForm.data.touch_channel}
                                onChange={(e) => attachForm.setData('touch_channel', e.target.value)}
                                className="h-10 rounded-xl"
                            />
                        </div>

                        <DialogFooter className="pt-2">
                            <Button type="button" variant="outline" onClick={() => setAttachOpen(false)} className="rounded-xl">
                                Cancel
                            </Button>
                            <Button type="submit" disabled={attachForm.processing} className="rounded-xl bg-primary text-white">
                                Record Touch
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </div>
    );
}

CampaignShow.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;

