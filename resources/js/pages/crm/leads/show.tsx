import { type ColumnDef } from '@tanstack/react-table';
import { FormEvent, useEffect, useMemo, useState } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { AlertTriangle, Calendar, Check, Copy, GitMerge, Plus } from 'lucide-react';
import type { ReactNode } from 'react';
import AuditHistory from '../../../components/audit/audit-history';
import DataTable from '../../../components/common/data-table';
import DetailHeader, { type DetailTab } from '../../../components/common/detail-header';
import FlashMessage from '../../../components/common/flash-message';
import StatusBadge from '../../../components/common/status-badge';
import ActivityList from '../../../components/crm/activity-list';
import DefinitionList from '../../../components/crm/definition-list';
import LeadMergeModal from '../../../components/crm/lead-merge-modal';
import SectionCard from '../../../components/crm/section-card';
import StatusChanger from '../../../components/crm/status-changer';
import Button from '../../../components/ui/button';
import ButtonLink from '../../../components/ui/button-link';
import FormField from '../../../components/ui/form-field';
import { IconPencil } from '../../../components/ui/icons';
import Input from '../../../components/ui/input';
import Select from '../../../components/ui/select';
import { useTab } from '../../../hooks/use-tab';
import AppLayout from '../../../layouts/app-layout';
import { fullName } from '../../../lib/format';
import type { ActivityRow, DuplicateLeadCandidate, LeadDetail, OrganizationRow, StatusOption } from '../../../types/crm';

type LeadSlaSummary = {
    first_response_target_minutes: number;
    first_response_due_at: string | null;
    first_response_breached: boolean;
    first_response_status: 'met' | 'breached' | 'pending' | 'not_applicable' | string;
    stale_threshold_days: number;
    is_stale: boolean;
    days_since_contact: number;
};

type Props = {
    lead: LeadDetail;
    sla?: LeadSlaSummary;
    next_statuses?: StatusOption[];
    activities?: ActivityRow[];
    organizations?: OrganizationRow[];
    customFields?: Record<string, string | number | boolean | null>;
    suggested_amount?: number;
    can?: { update?: boolean; convert?: boolean; merge?: boolean };
};

type OpportunityItem = {
    id: number;
    number: string;
    name: string;
    estimated_amount?: number | string | null;
    stage?: { id: number; name: string; color?: string } | null;
    created_at?: string;
    converted?: boolean;
};

function statusValue(status: LeadDetail['status']): string {
    return typeof status === 'string' ? status : status.value;
}

function scoreToneClass(badge?: string | null): string {
    if (badge === 'hot') {
        return 'border border-red-500/20 bg-red-500/10 text-red-600';
    }
    if (badge === 'warm') {
        return 'border border-amber-500/20 bg-amber-500/10 text-amber-600';
    }
    return 'border border-slate-500/20 bg-slate-500/10 text-slate-600';
}

function scoreLabel(badge?: string | null): string {
    if (badge === 'hot') {
        return '🔥 Hot';
    }
    if (badge === 'warm') {
        return '🟡 Warm';
    }
    return '❄️ Cold';
}

function formatDate(value?: string | null, withTime = false): string {
    if (!value) {
        return '—';
    }

    const date = new Date(value);

    if (Number.isNaN(date.getTime())) {
        return '—';
    }

    return withTime ? date.toLocaleString() : date.toLocaleDateString();
}

function isOverdue(activity: ActivityRow): boolean {
    return String(activity.status ?? 'open') === 'open' && Boolean(activity.due_at) && new Date(activity.due_at as string).getTime() < Date.now();
}

function activityStatusLabel(activity: ActivityRow): string {
    return isOverdue(activity) ? 'overdue' : String(activity.status ?? 'open');
}

export default function LeadsShow({
    lead,
    sla,
    next_statuses = [],
    activities = [],
    organizations = [],
    customFields = {},
    suggested_amount = 0,
    can = {},
}: Props) {
    const status = statusValue(lead.status);
    const statusLabel = status.replaceAll('_', ' ');
    const customer = lead.converted_customer ?? lead.customer;
    const name = fullName(lead.first_name, lead.last_name) || lead.company_name || 'Lead';
    const isConverted = status === 'converted';
    const canConvert = Boolean(can.convert) && !isConverted;

    const [copied, setCopied] = useState(false);
    const [tab, setTab] = useTab(['overview', 'activities', 'opportunities', 'convert']);
    const [activityStatus, setActivityStatus] = useState('all');
    const [activityType, setActivityType] = useState('all');
    const [isMergeModalOpen, setIsMergeModalOpen] = useState(false);
    const [duplicateCandidates, setDuplicateCandidates] = useState<DuplicateLeadCandidate[]>([]);

    useEffect(() => {
        if (!can.merge) return;
        const params = new URLSearchParams({
            lead_id: String(lead.id),
            exclude_lead_id: String(lead.id),
        });
        if (lead.email) params.set('email', lead.email);
        if (lead.phone) params.set('phone', lead.phone);
        if (lead.company_name) params.set('company', lead.company_name);

        fetch(`/crm/leads/check-duplicates?${params.toString()}`)
            .then((res) => res.json())
            .then((json) => {
                if (Array.isArray(json.duplicate_leads)) {
                    setDuplicateCandidates(json.duplicate_leads);
                }
            })
            .catch(() => {});
    }, [lead.id, lead.email, lead.phone, lead.company_name, can.merge]);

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

    function copyLeadNumber() {
        if (!lead.number) {
            return;
        }

        navigator.clipboard.writeText(lead.number);
        setCopied(true);
        setTimeout(() => setCopied(false), 2000);
    }

    const opportunityItems = useMemo<OpportunityItem[]>(() => {
        const items: OpportunityItem[] = (lead.opportunities ?? []).map((opportunity) => ({ ...opportunity, converted: false }));
        const converted = lead.converted_opportunity;

        if (converted && !items.some((item) => item.id === converted.id)) {
            items.push({ id: converted.id, number: converted.number, name: converted.name ?? converted.number, converted: true });
        }

        return items;
    }, [lead]);

    const activityTypes = useMemo(() => [...new Set(activities.map((activity) => String(activity.type)))].sort(), [activities]);

    const filteredActivities = useMemo(
        () =>
            activities.filter((activity) => {
                const matchesStatus =
                    activityStatus === 'all'
                        ? true
                        : activityStatus === 'overdue'
                          ? isOverdue(activity)
                          : String(activity.status ?? 'open') === activityStatus;
                const matchesType = activityType === 'all' || String(activity.type) === activityType;

                return matchesStatus && matchesType;
            }),
        [activities, activityStatus, activityType],
    );

    const activityColumns = useMemo<ColumnDef<ActivityRow>[]>(
        () => [
            {
                id: 'number',
                accessorKey: 'number',
                header: 'Number',
                cell: ({ row }) =>
                    row.original.number ? (
                        <Link href={`/crm/activities/${row.original.id}`} className="font-medium text-primary hover:underline">
                            {row.original.number}
                        </Link>
                    ) : (
                        '—'
                    ),
            },
            {
                id: 'type',
                accessorKey: 'type',
                header: 'Type',
                cell: ({ row }) => String(row.original.type).replaceAll('_', ' '),
            },
            {
                id: 'subject',
                accessorKey: 'subject',
                header: 'Subject',
            },
            {
                id: 'status',
                accessorFn: (row) => activityStatusLabel(row),
                header: 'Status',
                cell: ({ row }) => {
                    const label = activityStatusLabel(row.original);

                    return <StatusBadge status={label} label={label.replaceAll('_', ' ')} />;
                },
            },
            {
                id: 'assigned_to',
                accessorFn: (row) => row.assigned_to?.name ?? '',
                header: 'Assignee',
                cell: ({ row }) => row.original.assigned_to?.name ?? '—',
            },
            {
                id: 'owner',
                accessorFn: (row) => row.owner?.name ?? '',
                header: 'Owner',
                cell: ({ row }) => row.original.owner?.name ?? '—',
            },
            {
                id: 'due_at',
                accessorKey: 'due_at',
                header: 'Due',
                cell: ({ row }) => formatDate(row.original.due_at, true),
            },
            {
                id: 'completed_at',
                accessorKey: 'completed_at',
                header: 'Completed',
                cell: ({ row }) => formatDate(row.original.completed_at),
            },
        ],
        [],
    );

    const tabs: DetailTab[] = [
        { key: 'overview', label: 'Overview' },
        { key: 'activities', label: 'Activities', count: activities.length },
        { key: 'opportunities', label: 'Opportunities', count: opportunityItems.length },
        ...(canConvert ? [{ key: 'convert', label: 'Convert lead' }] : []),
    ];

    const activeTab = tabs.some((item) => item.key === tab) ? tab : 'overview';

    // Determine preview items for Deliverable E
    const previewOrg =
        convertForm.data.party_type === 'organization'
            ? convertForm.data.organization_id
                ? (organizations.find((o) => String(o.id) === String(convertForm.data.organization_id))?.name ?? `Existing Org (ID: ${convertForm.data.organization_id})`)
                : convertForm.data.organization_name
                  ? `Create New Org: "${convertForm.data.organization_name}"`
                  : 'None'
            : 'None (Individual)';

    const previewContact = lead.contact
        ? `Reuse Existing Contact: ${lead.contact.first_name} ${lead.contact.last_name}`
        : `Create New Contact: ${name}`;

    const previewCustomer = lead.customer
        ? `Reuse Linked Customer #${lead.customer.number}`
        : convertForm.data.create_customer
          ? `Create New ${convertForm.data.party_type} Customer`
          : 'Do Not Create Customer';

    const previewOpportunity = convertForm.data.create_opportunity
        ? `Create Opportunity: "${convertForm.data.opportunity_name}"`
        : 'Do Not Create Opportunity';

    const addActivityHref = `/crm/activities/create?related_type=lead&related_id=${lead.id}`;

    return (
        <div className="space-y-6">
            <Head title={`${lead.number} - Lead`} />

            <DetailHeader
                breadcrumbs={[{ label: 'CRM', href: '/crm/leads' }, { label: 'Leads', href: '/crm/leads' }, { label: lead.number }]}
                avatar={name}
                title={name}
                badges={
                    <div className="flex flex-wrap items-center gap-1.5">
                        <StatusBadge status={status} label={statusLabel} />
                        {sla?.first_response_breached && <StatusBadge status="overdue" label="SLA Breached" />}
                        {sla?.is_stale && <StatusBadge status="amber" label={`Stale (${sla.days_since_contact}d)`} />}
                    </div>
                }
                meta={
                    <div className="flex flex-wrap items-center gap-x-4 gap-y-1">
                        <button
                            type="button"
                            onClick={copyLeadNumber}
                            className="-ml-1 inline-flex items-center gap-1.5 rounded-md px-1 py-0.5 font-mono text-[13px] font-semibold text-[#003F94] transition-colors hover:bg-[#E8F1FF] cursor-pointer"
                            title="Click to copy lead number"
                            aria-label={`Copy lead number ${lead.number}`}
                        >
                            {copied ? <Check className="size-3 text-emerald-600" /> : <Copy className="size-3.5 text-[#5B6B86]" />}
                            <span>{lead.number}</span>
                            {copied && <span className="font-sans text-[10px] font-bold text-emerald-600">Copied!</span>}
                        </button>

                        <span>
                            Owner <strong className="font-semibold text-[#0A1F44]">{lead.owner?.name ?? 'Unassigned'}</strong>
                        </span>

                        <span>Added {formatDate(lead.created_at)}</span>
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
                        {can.merge && (
                            <Button
                                type="button"
                                variant="secondary"
                                onClick={() => setIsMergeModalOpen(true)}
                                className="gap-1.5"
                            >
                                <GitMerge className="size-3.5" />
                                <span>Merge duplicate</span>
                                {duplicateCandidates.length > 0 && (
                                    <span className="ml-0.5 px-1.5 py-0.2 rounded-full text-[10px] font-bold bg-amber-500 text-white">
                                        {duplicateCandidates.length}
                                    </span>
                                )}
                            </Button>
                        )}
                        {canConvert && (
                            <Button type="button" variant="primary" onClick={() => setTab('convert')}>
                                Convert lead
                            </Button>
                        )}
                    </div>
                }
                tabs={tabs}
                activeTab={activeTab}
                onTabChange={setTab}
            />

            <FlashMessage />

            {(sla?.first_response_breached || sla?.is_stale) && (
                <div className="space-y-2.5">
                    {sla.first_response_breached && (
                        <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-rose-300 bg-rose-50/90 px-4 py-3 text-rose-900">
                            <div className="flex items-start gap-2.5">
                                <AlertTriangle className="mt-0.5 size-4.5 shrink-0 text-rose-600" />
                                <div className="text-xs">
                                    <p className="font-bold text-rose-950">First-Response SLA Breached</p>
                                    <p className="mt-0.5 text-rose-800">
                                        {lead.first_response_at
                                            ? `First response was logged after the ${sla.first_response_target_minutes}-minute SLA target.`
                                            : `No qualifying human response yet — target was ${sla.first_response_target_minutes} minute(s) from creation.`}
                                    </p>
                                </div>
                            </div>
                            <ButtonLink href={addActivityHref} variant="secondary" size="sm">
                                Log response
                            </ButtonLink>
                        </div>
                    )}
                    {sla.is_stale && (
                        <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-300 bg-amber-50/90 px-4 py-3 text-amber-900">
                            <div className="flex items-start gap-2.5">
                                <AlertTriangle className="mt-0.5 size-4.5 shrink-0 text-amber-600" />
                                <div className="text-xs">
                                    <p className="font-bold text-amber-950">Stale Lead ({sla.days_since_contact} days without contact)</p>
                                    <p className="mt-0.5 text-amber-800">
                                        No qualifying contact recorded in the last {sla.stale_threshold_days} day(s). Schedule a follow-up or update the lead status.
                                    </p>
                                </div>
                            </div>
                            <ButtonLink href={addActivityHref} variant="secondary" size="sm">
                                Add follow-up
                            </ButtonLink>
                        </div>
                    )}
                </div>
            )}

            {activeTab === 'overview' && (
                <div className="space-y-6">
                    {can.merge && duplicateCandidates.length > 0 && (
                        <div className="rounded-xl border border-amber-300 bg-amber-50/80 p-4 shadow-xs flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3">
                            <div className="flex items-start gap-3">
                                <div className="p-2 rounded-lg bg-amber-100 text-amber-800 shrink-0 mt-0.5">
                                    <AlertTriangle className="size-5" />
                                </div>
                                <div>
                                    <h4 className="text-sm font-bold text-amber-950">
                                        Potential Duplicate Leads Detected ({duplicateCandidates.length})
                                    </h4>
                                    <p className="text-xs text-amber-800 mt-0.5">
                                        We detected {duplicateCandidates.length} potential duplicate record(s) matching this lead&apos;s email, phone, or company. Review side-by-side evidence and merge into one record.
                                    </p>
                                </div>
                            </div>
                            <Button
                                type="button"
                                variant="secondary"
                                size="sm"
                                onClick={() => setIsMergeModalOpen(true)}
                                className="shrink-0 bg-white hover:bg-amber-100 text-amber-900 border-amber-300 gap-1.5"
                            >
                                <GitMerge className="size-3.5" />
                                <span>Review & Merge</span>
                            </Button>
                        </div>
                    )}

                    <div className="grid gap-6 lg:grid-cols-3">
                    <div className="space-y-6 lg:col-span-2">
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
                                        label: 'First touch campaign',
                                        value: lead.first_touch_campaign ? (
                                            <Link className="font-semibold text-[#0057C6] hover:underline" href={`/crm/campaigns/${lead.first_touch_campaign.id}`}>
                                                {lead.first_touch_campaign.name} ({lead.first_touch_campaign.number})
                                            </Link>
                                        ) : (
                                            '—'
                                        ),
                                    },
                                    ...(lead.last_touch_campaign && lead.last_touch_campaign.id !== lead.first_touch_campaign?.id
                                        ? [
                                              {
                                                  label: 'Last touch campaign',
                                                  value: (
                                                      <Link
                                                          className="font-semibold text-[#0057C6] hover:underline"
                                                          href={`/crm/campaigns/${lead.last_touch_campaign.id}`}
                                                      >
                                                          {lead.last_touch_campaign.name} ({lead.last_touch_campaign.number})
                                                      </Link>
                                                  ),
                                              },
                                          ]
                                        : []),
                                ]}
                            />
                        </SectionCard>

                        <SectionCard title="Ownership & links">
                            <DefinitionList
                                items={[
                                    { label: 'Owner', value: lead.owner?.name },
                                    { label: 'Assigned to', value: lead.assigned_to?.name },
                                    { label: 'Responsible team', value: lead.organizational_unit?.name ?? '—' },
                                    ...(sla
                                        ? [
                                              {
                                                  label: 'First-response SLA',
                                                  value:
                                                      sla.first_response_status === 'breached' ? (
                                                          <StatusBadge status="overdue" label="Breached" />
                                                      ) : sla.first_response_status === 'met' ? (
                                                          <StatusBadge status="active" label="Met" />
                                                      ) : sla.first_response_status === 'pending' ? (
                                                          <span className="inline-flex flex-wrap items-center gap-1.5">
                                                              <StatusBadge status="new" label="Pending" />
                                                              {sla.first_response_due_at && (
                                                                  <span className="text-xs text-muted-foreground">
                                                                      due {formatDate(sla.first_response_due_at, true)}
                                                                  </span>
                                                              )}
                                                          </span>
                                                      ) : (
                                                          '—'
                                                      ),
                                              },
                                          ]
                                        : []),
                                    ...(lead.first_response_at
                                        ? [{ label: 'First response', value: formatDate(lead.first_response_at, true) }]
                                        : []),
                                    ...(lead.last_contacted_at ? [{ label: 'Last contacted', value: formatDate(lead.last_contacted_at, true) }] : []),
                                    {
                                        label: 'Linked contact',
                                        value: lead.contact ? (
                                            <Link className="text-primary hover:underline" href={`/crm/contacts/${lead.contact.id}`}>
                                                {lead.contact.first_name} {lead.contact.last_name}
                                            </Link>
                                        ) : (
                                            '—'
                                        ),
                                    },
                                    {
                                        label: 'Linked organization',
                                        value: lead.organization ? (
                                            <Link className="text-primary hover:underline" href={`/crm/organizations/${lead.organization.id}`}>
                                                {lead.organization.name}
                                            </Link>
                                        ) : (
                                            '—'
                                        ),
                                    },
                                    {
                                        label: 'Linked customer',
                                        value: customer ? (
                                            <Link className="text-primary hover:underline" href={`/crm/customers/${customer.id}`}>
                                                {customer.number ?? customer.customer_number ?? `#${customer.id}`}{' '}
                                                {customer.party_type ? `(${customer.party_type})` : ''}
                                            </Link>
                                        ) : (
                                            '—'
                                        ),
                                    },
                                ]}
                            />
                        </SectionCard>

                        <SectionCard title="Score & qualification">
                            <div className="space-y-4">
                                <div className="flex flex-wrap items-start justify-between gap-4">
                                    <div className="flex flex-wrap items-center gap-3">
                                        <span className={`inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-sm font-semibold ${scoreToneClass(lead.score_badge)}`}>
                                            {scoreLabel(lead.score_badge)}
                                        </span>
                                        <div className="flex items-baseline gap-1">
                                            <span className="font-mono text-2xl font-bold text-foreground">{lead.numerical_score ?? 15}</span>
                                            <span className="text-xs text-muted-foreground">/ 100</span>
                                        </div>
                                        <span className="rounded-md bg-muted px-2 py-0.5 text-xs text-muted-foreground">
                                            {lead.score_source === 'manual' ? '📌 Manually pinned' : '⚡ Auto-calculated'}
                                        </span>
                                    </div>

                                    {can.update && (
                                        <div className="flex flex-wrap items-center gap-1.5">
                                            <span className="mr-1 text-xs text-muted-foreground">Pin badge:</span>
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
                                                className={`rounded border px-2 py-1 text-xs transition ${
                                                    lead.score_badge === 'hot' && lead.score_source === 'manual'
                                                        ? 'border-red-500 bg-red-500/20 font-semibold text-red-600'
                                                        : 'border-border text-foreground hover:bg-muted'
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
                                                className={`rounded border px-2 py-1 text-xs transition ${
                                                    lead.score_badge === 'warm' && lead.score_source === 'manual'
                                                        ? 'border-amber-500 bg-amber-500/20 font-semibold text-amber-600'
                                                        : 'border-border text-foreground hover:bg-muted'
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
                                                className={`rounded border px-2 py-1 text-xs transition ${
                                                    lead.score_badge === 'cold' && lead.score_source === 'manual'
                                                        ? 'border-slate-500 bg-slate-500/20 font-semibold text-slate-600'
                                                        : 'border-border text-foreground hover:bg-muted'
                                                }`}
                                                title="Pin Cold"
                                            >
                                                ❄️ Cold
                                            </button>
                                            {lead.score_source === 'manual' && (
                                                <button
                                                    type="button"
                                                    onClick={() => router.post(`/crm/leads/${lead.id}/badge`, { action: 'unpin' })}
                                                    className="ml-1 rounded border border-border bg-background px-2 py-1 text-xs text-muted-foreground transition hover:bg-muted hover:text-foreground"
                                                    title="Reset to automatic score calculation"
                                                >
                                                    Reset (Unpin)
                                                </button>
                                            )}
                                        </div>
                                    )}
                                </div>

                                <div>
                                    <div className="mb-1 flex items-center justify-between text-xs">
                                        <span className="font-medium text-foreground">Qualification progress</span>
                                        <span className="font-mono text-muted-foreground">{lead.qualification_progress ?? 0}% completed</span>
                                    </div>
                                    <div className="h-2 w-full overflow-hidden rounded-full bg-muted">
                                        <div
                                            className="h-full rounded-full bg-emerald-500 transition-all duration-300"
                                            style={{ width: `${Math.min(100, Math.max(0, lead.qualification_progress ?? 0))}%` }}
                                        />
                                    </div>
                                </div>

                                {(lead.disqualification_reason || lead.qualification_notes) && (
                                    <div className="rounded-lg border border-amber-500/20 bg-amber-50/50 p-3 text-xs space-y-1">
                                        {lead.disqualification_reason && (
                                            <div className="flex items-center gap-2">
                                                <span className="font-semibold text-amber-900">Disqualification Reason:</span>
                                                <span className="font-medium text-amber-800">{lead.disqualification_reason}</span>
                                            </div>
                                        )}
                                        {lead.qualification_notes && (
                                            <div>
                                                <span className="font-semibold text-amber-900 block mb-0.5">Qualification Notes:</span>
                                                <p className="whitespace-pre-wrap text-amber-800">{lead.qualification_notes}</p>
                                            </div>
                                        )}
                                    </div>
                                )}
                            </div>
                        </SectionCard>

                        {lead.notes && (
                            <SectionCard title="Notes">
                                <p className="whitespace-pre-wrap text-sm text-foreground">{lead.notes}</p>
                            </SectionCard>
                        )}

                        {Object.keys(customFields).length > 0 && (
                            <SectionCard title="Custom fields">
                                <DefinitionList items={Object.entries(customFields).map(([label, value]) => ({ label, value: String(value ?? '—') }))} />
                            </SectionCard>
                        )}

                        {(lead.products?.length ?? 0) > 0 && (
                            <SectionCard title="Products of interest">
                                <div className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-2xs">
                                    <table className="w-full text-left text-xs">
                                        <thead className="bg-slate-50/90 text-[11px] font-bold uppercase tracking-wider text-slate-600 border-b border-slate-200">
                                            <tr>
                                                <th className="py-2.5 px-3 text-center w-8">#</th>
                                                <th className="py-2.5 px-3">Product</th>
                                                <th className="py-2.5 px-3 w-20 text-right">Qty</th>
                                                <th className="py-2.5 px-3 w-24 text-right">Price</th>
                                                <th className="py-2.5 px-3 w-24 text-right">Discount</th>
                                                <th className="py-2.5 px-3 w-28 text-right">Total</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-slate-100">
                                            {lead.products!.map((product, index) => {
                                                const quantity = Number(product.pivot?.quantity ?? 1);
                                                const unitPrice = Number(product.pivot?.unit_price ?? product.unit_price ?? 0);
                                                const discount = Number(product.pivot?.discount_amount ?? 0);
                                                const lineTotal = Math.max(0, quantity * unitPrice - discount);

                                                return (
                                                    <tr key={product.id}>
                                                        <td className="py-2.5 px-3 text-center">
                                                            <span className="inline-flex size-5 items-center justify-center rounded-full bg-slate-100 text-[10px] font-bold text-slate-600">
                                                                {index + 1}
                                                            </span>
                                                        </td>
                                                        <td className="py-2.5 px-3">
                                                            <div className="font-medium text-slate-800">
                                                                {product.name} {product.sku ? `(${product.sku})` : ''}
                                                            </div>
                                                            {product.pivot?.plan_name && (
                                                                <div className="text-[11px] text-slate-500">Tier: {product.pivot.plan_name}</div>
                                                            )}
                                                            {product.pivot?.description && (
                                                                <div className="text-[11px] text-slate-500">{product.pivot.description}</div>
                                                            )}
                                                        </td>
                                                        <td className="py-2.5 px-3 text-right font-mono text-slate-700">{quantity}</td>
                                                        <td className="py-2.5 px-3 text-right font-mono text-slate-700">
                                                            {unitPrice.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}
                                                        </td>
                                                        <td className="py-2.5 px-3 text-right font-mono text-emerald-600">
                                                            {discount > 0
                                                                ? `-${discount.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`
                                                                : '—'}
                                                        </td>
                                                        <td className="py-2.5 px-3 text-right font-mono font-semibold text-slate-900">
                                                            {lineTotal.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}
                                                        </td>
                                                    </tr>
                                                );
                                            })}
                                        </tbody>
                                    </table>
                                </div>
                                <p className="mt-2 text-xs text-slate-500">
                                    These lines seed the opportunity&apos;s quotation when this lead is converted.
                                </p>
                            </SectionCard>
                        )}

                        {can.update && !isConverted && (
                            <SectionCard title="Status">
                                <StatusChanger url={`/crm/leads/${lead.id}/status`} options={next_statuses} />
                            </SectionCard>
                        )}
                    </div>

                    <aside className="space-y-6">
                        <SectionCard title="Quick actions">
                            <div className="flex flex-col gap-2">
                                {can.update && (
                                    <ButtonLink href={`/crm/leads/${lead.id}/edit`} variant="secondary" className="w-full">
                                        <IconPencil className="size-3.5" />
                                        <span>Edit lead</span>
                                    </ButtonLink>
                                )}
                                <ButtonLink href={`/crm/activities/create?type=meeting&related_type=lead&related_id=${lead.id}`} variant="outline" className="w-full">
                                    <Calendar className="size-3.5" />
                                    <span>Schedule meeting</span>
                                </ButtonLink>
                                <ButtonLink href={addActivityHref} variant="outline" className="w-full">
                                    <Plus className="size-3.5" />
                                    <span>Log activity</span>
                                </ButtonLink>
                                {canConvert && (
                                    <Button type="button" variant="primary" className="w-full" onClick={() => setTab('convert')}>
                                        Convert lead
                                    </Button>
                                )}
                            </div>
                        </SectionCard>

                        <ActivityList activities={activities.slice(0, 5)} />
                        <Button type="button" variant="ghost" className="w-full" onClick={() => setTab('activities')}>
                            View all activities ({activities.length})
                        </Button>
                    </aside>
                </div>
            </div>
        )}

            {activeTab === 'activities' && (
                <section>
                    <div className="mb-4 flex flex-wrap items-end justify-between gap-3">
                        <div>
                            <h2 className="text-lg font-bold text-foreground">Activities</h2>
                            <p className="text-sm text-muted-foreground">
                                {filteredActivities.length === activities.length
                                    ? `${activities.length} recorded for this lead`
                                    : `${filteredActivities.length} of ${activities.length} shown`}
                            </p>
                        </div>
                        <div className="flex flex-wrap gap-2">
                            <ButtonLink href={`/crm/activities/create?type=meeting&related_type=lead&related_id=${lead.id}`} variant="outline">
                                <Calendar className="size-3.5" />
                                <span>Schedule meeting</span>
                            </ButtonLink>
                            <ButtonLink href={addActivityHref} variant="secondary">
                                <Plus className="size-3.5" />
                                <span>Log activity</span>
                            </ButtonLink>
                        </div>
                    </div>

                    <DataTable
                        columns={activityColumns}
                        data={filteredActivities}
                        getRowId={(row) => String(row.id)}
                        emptyMessage={activities.length === 0 ? 'No activities are recorded for this lead yet.' : 'No activities match the selected filters.'}
                        searchPlaceholder="Search activities…"
                        csvFilename={`lead-${lead.number}-activities.csv`}
                        filters={
                            <>
                                <Select
                                    aria-label="Filter activities by status"
                                    value={activityStatus}
                                    onChange={(event) => setActivityStatus(event.target.value)}
                                    className="h-10 w-44"
                                >
                                    <option value="all">All statuses</option>
                                    <option value="overdue">Overdue</option>
                                    <option value="open">Open</option>
                                    <option value="completed">Completed</option>
                                    <option value="cancelled">Cancelled</option>
                                </Select>
                                <Select
                                    aria-label="Filter activities by type"
                                    value={activityType}
                                    onChange={(event) => setActivityType(event.target.value)}
                                    className="h-10 w-40"
                                >
                                    <option value="all">All types</option>
                                    {activityTypes.map((type) => (
                                        <option key={type} value={type}>
                                            {type.replaceAll('_', ' ')}
                                        </option>
                                    ))}
                                </Select>
                                {(activityStatus !== 'all' || activityType !== 'all') && (
                                    <button
                                        type="button"
                                        onClick={() => {
                                            setActivityStatus('all');
                                            setActivityType('all');
                                        }}
                                        className="text-xs font-semibold text-primary hover:underline"
                                    >
                                        Clear filters
                                    </button>
                                )}
                            </>
                        }
                    />
                </section>
            )}

            {activeTab === 'opportunities' && (
                <SectionCard
                    title="Associated opportunities"
                    actions={
                        canConvert ? (
                            <Button type="button" variant="secondary" size="sm" onClick={() => setTab('convert')}>
                                Convert lead
                            </Button>
                        ) : undefined
                    }
                >
                    {opportunityItems.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            No opportunities are linked to this lead yet. Convert the lead to create a customer and, optionally, an opportunity.
                        </p>
                    ) : (
                        <div className="divide-y divide-border">
                            {opportunityItems.map((opportunity) => (
                                <div key={opportunity.id} className="flex flex-wrap items-center justify-between gap-2 py-2 text-sm">
                                    <div className="min-w-0">
                                        <Link href={`/crm/opportunities/${opportunity.id}`} className="font-medium text-primary hover:underline">
                                            {opportunity.name || opportunity.number}
                                        </Link>
                                        <span className="ml-2 font-mono text-xs text-muted-foreground">({opportunity.number})</span>
                                    </div>
                                    <div className="flex items-center gap-2">
                                        {opportunity.estimated_amount && (
                                            <span className="font-mono text-xs text-muted-foreground">${Number(opportunity.estimated_amount).toLocaleString()}</span>
                                        )}
                                        {opportunity.stage && (
                                            <span className="rounded-full bg-muted px-2.5 py-0.5 text-xs font-medium text-foreground">{opportunity.stage.name}</span>
                                        )}
                                        {opportunity.converted && (
                                            <span className="rounded-full border border-violet-500/20 bg-violet-500/10 px-2.5 py-0.5 text-xs font-medium text-violet-600">
                                                Converted
                                            </span>
                                        )}
                                    </div>
                                </div>
                            ))}
                        </div>
                    )}
                </SectionCard>
            )}

            {activeTab === 'convert' && canConvert && (
                <div className="grid gap-6 lg:grid-cols-3">
                    <div className="lg:col-span-2">
                        <SectionCard title="Convert lead">
                            <p className="mb-4 rounded-[10px] bg-background px-3.5 py-2.5 text-sm text-muted-foreground">
                                Review the links below and configure the conversion outcome. The preview on the right updates as you change the options.
                            </p>

                            <form onSubmit={submitConvert} className="space-y-4">
                                <FormField label="Customer party type" htmlFor="party_type" error={convertForm.errors.party_type} required>
                                    <Select id="party_type" value={convertForm.data.party_type} onChange={(e) => convertForm.setData('party_type', e.target.value)}>
                                        <option value="organization">Organization</option>
                                        <option value="individual">Individual</option>
                                    </Select>
                                </FormField>

                                {convertForm.data.party_type === 'organization' && (
                                    <>
                                        <FormField label="Target organization" htmlFor="organization_id" error={convertForm.errors.organization_id}>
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
                                                <FormField label="Organization name" htmlFor="organization_name" error={convertForm.errors.organization_name} required>
                                                    <Input
                                                        id="organization_name"
                                                        value={convertForm.data.organization_name}
                                                        onChange={(e) => convertForm.setData('organization_name', e.target.value)}
                                                    />
                                                </FormField>
                                                <label className="flex cursor-pointer items-center gap-2 text-xs text-muted-foreground">
                                                    <input
                                                        type="checkbox"
                                                        checked={convertForm.data.confirm_create_organization}
                                                        onChange={(e) => convertForm.setData('confirm_create_organization', e.target.checked)}
                                                        className="rounded border-border"
                                                    />
                                                    Confirm creating a new organization from text
                                                </label>
                                            </>
                                        )}
                                    </>
                                )}

                                {!lead.customer_id && (
                                    <label className="flex cursor-pointer items-center gap-2 text-xs font-medium text-foreground">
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
                                    <label className="flex cursor-pointer items-center gap-2 text-xs font-medium text-foreground">
                                        <input
                                            type="checkbox"
                                            checked={convertForm.data.create_opportunity}
                                            onChange={(e) => {
                                                const checked = e.target.checked;
                                                convertForm.setData('create_opportunity', checked);
                                                if (checked && convertForm.data.estimated_amount === '' && suggested_amount > 0) {
                                                    convertForm.setData('estimated_amount', String(suggested_amount));
                                                }
                                            }}
                                            className="rounded border-border"
                                        />
                                        Create an opportunity
                                    </label>

                                    {convertForm.data.create_opportunity && (lead.products?.length ?? 0) > 0 && (
                                        <p className="text-xs text-muted-foreground">
                                            {lead.products!.length} linked product{lead.products!.length === 1 ? '' : 's'} will seed the opportunity&apos;s line items
                                            (estimated amount prefilled, editable).
                                        </p>
                                    )}

                                    {convertForm.data.create_opportunity && (
                                        <div className="mt-3 space-y-3">
                                            <FormField label="Opportunity name" htmlFor="opportunity_name" error={convertForm.errors.opportunity_name}>
                                                <Input
                                                    id="opportunity_name"
                                                    value={convertForm.data.opportunity_name}
                                                    onChange={(e) => convertForm.setData('opportunity_name', e.target.value)}
                                                />
                                            </FormField>
                                            <FormField label="Estimated amount ($)" htmlFor="estimated_amount" error={convertForm.errors.estimated_amount}>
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

                                <Button type="submit" loading={convertForm.processing} className="w-full">
                                    Confirm conversion
                                </Button>
                            </form>
                        </SectionCard>
                    </div>

                    <aside className="space-y-6">
                        <SectionCard title="Conversion preview">
                            <dl className="space-y-3">
                                <div>
                                    <dt className="text-[11px] font-semibold tracking-[0.08em] text-muted-foreground uppercase">Organization</dt>
                                    <dd className="mt-1 text-sm text-foreground">{previewOrg}</dd>
                                </div>
                                <div>
                                    <dt className="text-[11px] font-semibold tracking-[0.08em] text-muted-foreground uppercase">Contact</dt>
                                    <dd className="mt-1 text-sm text-foreground">{previewContact}</dd>
                                </div>
                                <div>
                                    <dt className="text-[11px] font-semibold tracking-[0.08em] text-muted-foreground uppercase">Customer</dt>
                                    <dd className="mt-1 text-sm text-foreground">{previewCustomer}</dd>
                                </div>
                                <div>
                                    <dt className="text-[11px] font-semibold tracking-[0.08em] text-muted-foreground uppercase">Opportunity</dt>
                                    <dd className="mt-1 text-sm text-foreground">{previewOpportunity}</dd>
                                </div>
                            </dl>
                        </SectionCard>

                        <SectionCard title="Before you convert">
                            <ul className="list-disc space-y-1.5 pl-4 text-sm text-muted-foreground">
                                <li>Conversion creates the records selected above and marks this lead as converted.</li>
                                <li>The lead keeps its source, campaign attribution, activities and history.</li>
                                <li>Check the preview carefully before confirming — this action completes the lead.</li>
                            </ul>
                        </SectionCard>
                    </aside>
                </div>
            )}

            <div className="mt-6">
                <AuditHistory type="lead" id={lead.id} />
            </div>

            {can.merge && (
                <LeadMergeModal
                    open={isMergeModalOpen}
                    onClose={() => setIsMergeModalOpen(false)}
                    currentLead={lead}
                    initialCandidates={duplicateCandidates}
                />
            )}
        </div>
    );
}

LeadsShow.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
