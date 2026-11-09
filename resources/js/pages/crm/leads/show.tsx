import { FormEvent, useState } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { Calendar, Check, Copy, Sparkles } from 'lucide-react';
import FlashMessage from '../../../components/common/flash-message';
import PageHeader from '../../../components/common/page-header';
import StatusBadge from '../../../components/common/status-badge';
import ActivityList from '../../../components/crm/activity-list';
import DefinitionList from '../../../components/crm/definition-list';
import EntityHeader from '../../../components/crm/entity-header';
import SectionCard from '../../../components/crm/section-card';
import StatusChanger from '../../../components/crm/status-changer';
import Button from '../../../components/ui/button';
import ButtonLink from '../../../components/ui/button-link';
import FormField from '../../../components/ui/form-field';
import { IconPencil } from '../../../components/ui/icons';
import Input from '../../../components/ui/input';
import Select from '../../../components/ui/select';
import AppLayout from '../../../layouts/app-layout';
import type { ActivityRow, LeadDetail, OrganizationRow, StatusOption } from '../../../types/crm';
import AuditHistory from '../../../components/audit/audit-history';

type Props = {
    lead: LeadDetail;
    next_statuses?: StatusOption[];
    activities?: ActivityRow[];
    organizations?: OrganizationRow[];
    can?: { update?: boolean; convert?: boolean };
};

function statusValue(status: LeadDetail['status']): string {
    return typeof status === 'string' ? status : status.value;
}

export default function LeadsShow({
    lead,
    next_statuses = [],
    activities = [],
    organizations = [],
    can = {},
}: Props) {
    const status = statusValue(lead.status);
    const customer = lead.converted_customer ?? lead.customer;

    const initialPartyType = lead.organization_id || lead.company_name ? 'organization' : 'individual';

    const convertForm = useForm({
        party_type: initialPartyType,
        organization_id: lead.organization_id ? String(lead.organization_id) : '',
        organization_name: lead.company_name ?? '',
        create_customer: !lead.customer_id,
        create_opportunity: false,
        opportunity_name: lead.company_name || `${lead.first_name} ${lead.last_name}`,
        estimated_amount: '',
        confirm_create_organization: false,
        confirm_duplicate_contact: false,
        use_existing_contact: false,
    });

    function submitConvert(event: FormEvent) {
        event.preventDefault();
        convertForm.post(`/crm/leads/${lead.id}/convert`);
    }

    const fullName = `${lead.first_name} ${lead.last_name}`.trim();

    // Determine preview items for Deliverable E
    const previewOrg = convertForm.data.party_type === 'organization'
        ? (convertForm.data.organization_id
            ? organizations.find((o) => String(o.id) === String(convertForm.data.organization_id))?.name ?? `Existing Org (ID: ${convertForm.data.organization_id})`
            : (convertForm.data.organization_name ? `Create New Org: "${convertForm.data.organization_name}"` : 'None'))
        : 'None (Individual)';

    const previewContact = lead.contact
        ? `Reuse Existing Contact: ${lead.contact.first_name} ${lead.contact.last_name}`
        : `Create New Contact: ${fullName}`;

    const previewCustomer = lead.customer
        ? `Reuse Linked Customer #${lead.customer.number}`
        : (convertForm.data.create_customer ? `Create New ${convertForm.data.party_type} Customer` : 'Do Not Create Customer');

    const previewOpportunity = convertForm.data.create_opportunity
        ? `Create Opportunity: "${convertForm.data.opportunity_name}"`
        : 'Do Not Create Opportunity';

    const [copied, setCopied] = useState(false);

    function copyLeadNumber() {
        if (!lead.number) return;
        navigator.clipboard.writeText(lead.number);
        setCopied(true);
        setTimeout(() => setCopied(false), 2000);
    }

    return (
        <>
            <Head title={`${lead.number} - Lead`} />
            <PageHeader
                backUrl="/crm/leads"
                breadcrumbs={[
                    { label: 'CRM', href: '/crm/leads' },
                    { label: 'Leads', href: '/crm/leads' },
                    { label: lead.number },
                ]}
                title={fullName || lead.company_name || 'Lead'}
                badge={<StatusBadge status={status} label={status} />}
                meta={
                    <div className="flex flex-wrap items-center gap-2">
                        <button
                            type="button"
                            onClick={copyLeadNumber}
                            className="inline-flex items-center gap-1.5 rounded-lg border border-border/80 bg-card px-2 py-0.5 font-mono text-xs font-semibold text-primary shadow-xs transition-colors hover:border-[#0057C6] hover:bg-secondary cursor-pointer"
                            title="Click to copy lead number"
                            aria-label={`Copy lead number ${lead.number}`}
                        >
                            {copied ? (
                                <Check className="size-3 text-emerald-600" />
                            ) : (
                                <Copy className="size-3 text-muted-foreground" />
                            )}
                            <span>{lead.number}</span>
                            {copied && <span className="text-[10px] font-sans font-bold text-emerald-600">Copied!</span>}
                        </button>

                        <span
                            className={`inline-flex items-center gap-1 rounded-lg px-2 py-0.5 text-xs font-semibold ${
                                lead.score_badge === 'hot'
                                    ? 'border border-red-500/20 bg-red-500/10 text-red-600'
                                    : lead.score_badge === 'warm'
                                      ? 'border border-amber-500/20 bg-amber-500/10 text-amber-600'
                                      : 'border border-slate-500/20 bg-slate-500/10 text-slate-600'
                            }`}
                        >
                            {lead.score_badge === 'hot' ? '🔥 Hot' : lead.score_badge === 'warm' ? '🟡 Warm' : '❄️ Cold'}{' '}
                            <span className="font-mono text-[11px] opacity-80">({lead.numerical_score ?? 15}/100)</span>
                        </span>

                        {lead.owner && (
                            <span className="inline-flex items-center gap-1 text-xs text-muted-foreground">
                                <span>Owner:</span>
                                <strong className="font-semibold text-foreground">{lead.owner.name}</strong>
                            </span>
                        )}

                        {lead.source && (
                            <span className="inline-flex items-center gap-1 text-xs text-muted-foreground">
                                <span>Source:</span>
                                <span className="rounded bg-muted px-1.5 py-0.5 font-medium text-foreground">
                                    {lead.source.name}
                                </span>
                            </span>
                        )}

                        {lead.created_at && (
                            <span className="text-xs text-muted-foreground">
                                Added {new Date(lead.created_at).toLocaleDateString()}
                            </span>
                        )}
                    </div>
                }
                actions={
                    <div className="flex flex-wrap items-center gap-2">
                        {can.update && (
                            <ButtonLink href={`/crm/leads/${lead.id}/edit`} variant="secondary">
                                <IconPencil className="size-3.5" />
                                <span>Edit</span>
                            </ButtonLink>
                        )}
                        <ButtonLink
                            href={`/crm/activities/create?type=meeting&related_type=lead&related_id=${lead.id}`}
                            variant="outline"
                        >
                            <Calendar className="size-3.5" />
                            <span>Schedule Meeting</span>
                        </ButtonLink>
                    </div>
                }
            />

            <FlashMessage />

            <div className="grid gap-6 lg:grid-cols-3">
                <div className="space-y-6 lg:col-span-2">
                    <EntityHeader
                        name={fullName || lead.company_name || 'Lead'}
                        title={fullName || lead.company_name || 'Lead'}
                        subline={lead.company_name}
                        subtitle={lead.company_name}
                        badge={<StatusBadge status={status} label={status} />}
                    />

                    <SectionCard title="Lead Intelligence & Scoring">
                        <div className="space-y-4">
                            <div className="flex flex-wrap items-center justify-between gap-4">
                                <div className="flex items-center gap-3">
                                    <span
                                        className={`inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-sm font-semibold ${lead.score_badge === 'hot'
                                                ? 'bg-red-500/10 text-red-600 dark:text-red-400 border border-red-500/20'
                                                : lead.score_badge === 'warm'
                                                    ? 'bg-amber-500/10 text-amber-600 dark:text-amber-400 border border-amber-500/20'
                                                    : 'bg-slate-500/10 text-slate-600 dark:text-slate-400 border border-slate-500/20'
                                            }`}
                                    >
                                        {lead.score_badge === 'hot' ? '🔥 Hot' : lead.score_badge === 'warm' ? '🟡 Warm' : '❄️ Cold'}
                                    </span>
                                    <div className="flex items-baseline gap-1">
                                        <span className="text-2xl font-bold font-mono text-foreground">{lead.numerical_score ?? 15}</span>
                                        <span className="text-xs text-muted-foreground">/ 100</span>
                                    </div>
                                    <span className="rounded-md bg-muted px-2 py-0.5 text-xs text-muted-foreground">
                                        {lead.score_source === 'manual' ? '📌 Manually Pinned' : '⚡ Auto-calculated'}
                                    </span>
                                </div>

                                {can.update && (
                                    <div className="flex items-center gap-1.5">
                                        <span className="text-xs text-muted-foreground mr-1">Pin badge:</span>
                                        <button
                                            type="button"
                                            onClick={() => {
                                                const reason = window.prompt('Please enter a reason for manually overriding this score badge to HOT:');
                                                if (reason === null) return;
                                                if (!reason.trim()) {
                                                    alert('A reason is required to manually override a score badge.');
                                                    return;
                                                }
                                                router.post(`/crm/leads/${lead.id}/badge`, { action: 'pin', badge: 'hot', reason: reason.trim() });
                                            }}
                                            className={`px-2 py-1 text-xs rounded border transition ${lead.score_badge === 'hot' && lead.score_source === 'manual'
                                                    ? 'bg-red-500/20 border-red-500 text-red-600 font-semibold'
                                                    : 'border-border hover:bg-muted text-foreground'
                                                }`}
                                            title="Pin Hot"
                                        >
                                            🔥 Hot
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() => {
                                                const reason = window.prompt('Please enter a reason for manually overriding this score badge to WARM:');
                                                if (reason === null) return;
                                                if (!reason.trim()) {
                                                    alert('A reason is required to manually override a score badge.');
                                                    return;
                                                }
                                                router.post(`/crm/leads/${lead.id}/badge`, { action: 'pin', badge: 'warm', reason: reason.trim() });
                                            }}
                                            className={`px-2 py-1 text-xs rounded border transition ${lead.score_badge === 'warm' && lead.score_source === 'manual'
                                                    ? 'bg-amber-500/20 border-amber-500 text-amber-600 font-semibold'
                                                    : 'border-border hover:bg-muted text-foreground'
                                                }`}
                                            title="Pin Warm"
                                        >
                                            🟡 Warm
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() => {
                                                const reason = window.prompt('Please enter a reason for manually overriding this score badge to COLD:');
                                                if (reason === null) return;
                                                if (!reason.trim()) {
                                                    alert('A reason is required to manually override a score badge.');
                                                    return;
                                                }
                                                router.post(`/crm/leads/${lead.id}/badge`, { action: 'pin', badge: 'cold', reason: reason.trim() });
                                            }}
                                            className={`px-2 py-1 text-xs rounded border transition ${lead.score_badge === 'cold' && lead.score_source === 'manual'
                                                    ? 'bg-slate-500/20 border-slate-500 text-slate-600 font-semibold'
                                                    : 'border-border hover:bg-muted text-foreground'
                                                }`}
                                            title="Pin Cold"
                                        >
                                            ❄️ Cold
                                        </button>
                                        {lead.score_source === 'manual' && (
                                            <button
                                                type="button"
                                                onClick={() => router.post(`/crm/leads/${lead.id}/badge`, { action: 'unpin' })}
                                                className="px-2 py-1 text-xs rounded border border-border bg-background hover:bg-muted text-muted-foreground hover:text-foreground transition ml-1"
                                                title="Reset to automatic score calculation"
                                            >
                                                Reset (Unpin)
                                            </button>
                                        )}
                                    </div>
                                )}
                            </div>

                            <div>
                                <div className="flex items-center justify-between text-xs mb-1">
                                    <span className="font-medium text-foreground">Qualification Progress</span>
                                    <span className="font-mono text-muted-foreground">{lead.qualification_progress ?? 0}% completed</span>
                                </div>
                                <div className="h-2 w-full rounded-full bg-muted overflow-hidden">
                                    <div
                                        className="h-full rounded-full bg-emerald-500 transition-all duration-300"
                                        style={{ width: `${Math.min(100, Math.max(0, lead.qualification_progress ?? 0))}%` }}
                                    />
                                </div>
                            </div>
                        </div>
                    </SectionCard>

                    <SectionCard title="Lead details">
                        <DefinitionList
                            items={[
                                { label: 'First name', value: lead.first_name },
                                { label: 'Last name', value: lead.last_name },
                                { label: 'Company', value: lead.company_name },
                                { label: 'Email', value: lead.email },
                                { label: 'Phone', value: lead.phone },
                                { label: 'Lead source', value: lead.source?.name },
                                {
                                    label: 'Campaign',
                                    value: lead.first_touch_campaign ? (
                                        <Link className="font-semibold text-[#0057C6] hover:underline" href={`/crm/campaigns/${lead.first_touch_campaign.id}`}>
                                            {lead.first_touch_campaign.name} ({lead.first_touch_campaign.number})
                                        </Link>
                                    ) : (
                                        '—'
                                    ),
                                },
                                { label: 'Owner', value: lead.owner?.name },
                                { label: 'Assigned to', value: lead.assigned_to?.name },
                                {
                                    label: 'Linked Contact',
                                    value: lead.contact ? (
                                        <Link className="text-primary hover:underline" href={`/crm/contacts/${lead.contact.id}`}>
                                            {lead.contact.first_name} {lead.contact.last_name}
                                        </Link>
                                    ) : (
                                        '—'
                                    ),
                                },
                                {
                                    label: 'Linked Organization',
                                    value: lead.organization ? (
                                        <Link className="text-primary hover:underline" href={`/crm/organizations/${lead.organization.id}`}>
                                            {lead.organization.name}
                                        </Link>
                                    ) : (
                                        '—'
                                    ),
                                },
                                {
                                    label: 'Linked Customer',
                                    value: customer ? (
                                        <Link className="text-primary hover:underline" href={`/crm/customers/${customer.id}`}>
                                            {customer.number ?? customer.customer_number ?? `#${customer.id}`} {customer.party_type ? `(${customer.party_type})` : ''}
                                        </Link>
                                    ) : (
                                        '—'
                                    ),
                                },
                            ]}
                        />
                    </SectionCard>

                    {lead.notes && (
                        <SectionCard title="Notes">
                            <p className="whitespace-pre-wrap text-sm text-foreground">{lead.notes}</p>
                        </SectionCard>
                    )}

                    {/* Linked Opportunities (Historical & Conversion) */}
                    {((lead.opportunities && lead.opportunities.length > 0) || lead.converted_opportunity) && (
                        <SectionCard title="Associated Opportunities">
                            <div className="divide-y divide-border">
                                {lead.converted_opportunity && !lead.opportunities?.some((o) => o.id === lead.converted_opportunity?.id) && (
                                    <div className="flex items-center justify-between py-2 text-sm">
                                        <div>
                                            <Link href={`/crm/opportunities/${lead.converted_opportunity.id}`} className="font-medium text-primary hover:underline">
                                                {lead.converted_opportunity.name || lead.converted_opportunity.number}
                                            </Link>
                                            <span className="ml-2 text-xs text-muted-foreground font-mono">({lead.converted_opportunity.number})</span>
                                        </div>
                                        <span className="rounded-full bg-violet-500/10 px-2.5 py-0.5 text-xs font-medium text-violet-600 border border-violet-500/20">
                                            Converted
                                        </span>
                                    </div>
                                )}
                                {lead.opportunities?.map((opp) => (
                                    <div key={opp.id} className="flex items-center justify-between py-2 text-sm">
                                        <div>
                                            <Link href={`/crm/opportunities/${opp.id}`} className="font-medium text-primary hover:underline">
                                                {opp.name}
                                            </Link>
                                            <span className="ml-2 text-xs text-muted-foreground font-mono">({opp.number})</span>
                                        </div>
                                        <div className="flex items-center gap-2">
                                            {opp.estimated_amount && (
                                                <span className="text-xs font-mono text-muted-foreground">${Number(opp.estimated_amount).toLocaleString()}</span>
                                            )}
                                            {opp.stage && (
                                                <span className="rounded-full bg-muted px-2 py-0.5 text-xs font-medium text-foreground">
                                                    {opp.stage.name}
                                                </span>
                                            )}
                                        </div>
                                    </div>
                                ))}
                            </div>
                        </SectionCard>
                    )}

                    {can.update && status !== 'converted' && (
                        <SectionCard title="Status">
                            <StatusChanger url={`/crm/leads/${lead.id}/status`} options={next_statuses} />
                        </SectionCard>
                    )}
                </div>

                <aside className="space-y-6">
                    {can.convert && status !== 'converted' && (
                        <SectionCard title="Convert lead">
                            <p className="mb-4 rounded-[10px] bg-background px-3.5 py-2.5 text-xs text-muted-foreground">
                                Review links and configure the conversion outcome.
                            </p>

                            <form onSubmit={submitConvert} className="space-y-4">
                                <FormField label="Customer Party Type" htmlFor="party_type" error={convertForm.errors.party_type} required>
                                    <Select
                                        id="party_type"
                                        value={convertForm.data.party_type}
                                        onChange={(e) => convertForm.setData('party_type', e.target.value)}
                                    >
                                        <option value="organization">Organization</option>
                                        <option value="individual">Individual</option>
                                    </Select>
                                </FormField>

                                {convertForm.data.party_type === 'organization' && (
                                    <>
                                        <FormField label="Target Organization" htmlFor="organization_id" error={convertForm.errors.organization_id}>
                                            <Select
                                                id="organization_id"
                                                value={convertForm.data.organization_id}
                                                onChange={(e) => convertForm.setData('organization_id', e.target.value)}
                                            >
                                                <option value="">Create from company name…</option>
                                                {organizations.map((org) => (
                                                    <option key={org.id} value={org.id}>
                                                        {org.name}
                                                    </option>
                                                ))}
                                            </Select>
                                        </FormField>
                                        {!convertForm.data.organization_id && (
                                            <>
                                                <FormField
                                                    label="Organization Name"
                                                    htmlFor="organization_name"
                                                    error={convertForm.errors.organization_name}
                                                    required
                                                >
                                                    <Input
                                                        id="organization_name"
                                                        value={convertForm.data.organization_name}
                                                        onChange={(e) => convertForm.setData('organization_name', e.target.value)}
                                                    />
                                                </FormField>
                                                <label className="flex items-center gap-2 text-xs text-muted-foreground cursor-pointer">
                                                    <input
                                                        type="checkbox"
                                                        checked={convertForm.data.confirm_create_organization}
                                                        onChange={(e) => convertForm.setData('confirm_create_organization', e.target.checked)}
                                                        className="rounded border-border"
                                                    />
                                                    Confirm creating new organization from text
                                                </label>
                                            </>
                                        )}
                                    </>
                                )}

                                {!lead.customer_id && (
                                    <label className="flex items-center gap-2 text-xs font-medium text-foreground cursor-pointer">
                                        <input
                                            type="checkbox"
                                            checked={convertForm.data.create_customer}
                                            onChange={(e) => convertForm.setData('create_customer', e.target.checked)}
                                            className="rounded border-border"
                                        />
                                        Create customer account
                                    </label>
                                )}

                                <div className="border-t border-border pt-3">
                                    <label className="flex items-center gap-2 text-xs font-medium text-foreground cursor-pointer">
                                        <input
                                            type="checkbox"
                                            checked={convertForm.data.create_opportunity}
                                            onChange={(e) => convertForm.setData('create_opportunity', e.target.checked)}
                                            className="rounded border-border"
                                        />
                                        Create an opportunity
                                    </label>

                                    {convertForm.data.create_opportunity && (
                                        <div className="mt-3 space-y-3">
                                            <FormField label="Opportunity Name" htmlFor="opportunity_name" error={convertForm.errors.opportunity_name}>
                                                <Input
                                                    id="opportunity_name"
                                                    value={convertForm.data.opportunity_name}
                                                    onChange={(e) => convertForm.setData('opportunity_name', e.target.value)}
                                                />
                                            </FormField>
                                            <FormField label="Estimated Amount ($)" htmlFor="estimated_amount" error={convertForm.errors.estimated_amount}>
                                                <Input
                                                    id="estimated_amount"
                                                    type="number"
                                                    value={convertForm.data.estimated_amount}
                                                    onChange={(e) => convertForm.setData('estimated_amount', e.target.value)}
                                                />
                                            </FormField>
                                        </div>
                                    )}
                                </div>

                                {/* Conversion Preview Box */}
                                <div className="rounded-xl border border-border bg-muted/40 p-3 text-xs space-y-1.5">
                                    <div className="font-semibold text-foreground mb-1">Conversion Preview</div>
                                    <div className="text-muted-foreground"><span className="font-medium text-foreground">Organization:</span> {previewOrg}</div>
                                    <div className="text-muted-foreground"><span className="font-medium text-foreground">Contact:</span> {previewContact}</div>
                                    <div className="text-muted-foreground"><span className="font-medium text-foreground">Customer:</span> {previewCustomer}</div>
                                    <div className="text-muted-foreground"><span className="font-medium text-foreground">Opportunity:</span> {previewOpportunity}</div>
                                </div>

                                <Button type="submit" loading={convertForm.processing} className="w-full">
                                    Confirm Conversion
                                </Button>
                            </form>
                        </SectionCard>
                    )}

                    <ActivityList activities={activities} />
                </aside>
            </div>
            <div className="mt-6">
                <AuditHistory type="lead" id={lead.id} />
            </div>
        </>
    );
}

LeadsShow.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
