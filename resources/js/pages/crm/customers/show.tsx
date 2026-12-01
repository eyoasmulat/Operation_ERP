import { Head, Link, useForm } from '@inertiajs/react';
import { useState, type FormEvent, type ReactNode } from 'react';
import { ArrowLeft, Calendar, FileText, Layers, LifeBuoy, Package, Pencil, Plus, Upload, UserPlus } from 'lucide-react';
import AuditHistory from '../../../components/audit/audit-history';
import DetailHeader, { type DetailTab } from '../../../components/common/detail-header';
import FlashMessage from '../../../components/common/flash-message';
import StatusBadge from '../../../components/common/status-badge';
import DefinitionList from '../../../components/crm/definition-list';
import RelatedActivities from '../../../components/crm/related-activities';
import SectionCard from '../../../components/crm/section-card';
import Button from '../../../components/ui/button';
import ButtonLink from '../../../components/ui/button-link';
import FormField from '../../../components/ui/form-field';
import Input from '../../../components/ui/input';
import Select from '../../../components/ui/select';
import Textarea from '../../../components/ui/textarea';
import AppLayout from '../../../layouts/app-layout';
import { fullName } from '../../../lib/format';
import type { ActivityRow, CrmLookups, CustomerRow, OpportunityRow } from '../../../types/crm';
import { SearchableSelect } from '@/components/common/searchable-select';

type TicketItem = {
    id: number;
    ticket_number: string;
    title: string;
    status: string;
    priority: string;
    target_resolution_on?: string | null;
    crm_meta?: {
        channel: string | null;
        first_response_at: string | null;
        sla_response_due_at: string | null;
        is_sla_breached: boolean;
        sla_status: string;
        contact?: { id: number; name: string } | null;
    } | null;
};

type DocumentItem = {
    id: number;
    original_filename: string;
    size_bytes: number | null;
    created_at: string;
    uploader?: { name: string } | null;
};

type ServiceItem = {
    id: number;
    status: string;
    billing_cycle?: string | null;
    product_plan_id?: number | null;
    plan_name?: string | null;
    starts_on: string;
    ends_on: string | null;
    next_billing_date?: string | null;
    last_billed_at?: string | null;
    contract_reference?: string | null;
    unit_price?: number | string | null;
    quantity?: number | string | null;
    currency_code?: string | null;
    notes: string | null;
    product?: { name: string } | null;
};

type ProjectItem = { id: number; name: string; project_number?: string; status?: string };

type CustomerDetail = CustomerRow & {
    tickets?: TicketItem[];
    documents?: DocumentItem[];
    contracted_services?: ServiceItem[];
    projects?: ProjectItem[];
    opportunities?: OpportunityRow[];
};

type Props = {
    customer: CustomerDetail;
    displayName?: string;
    section?: 'overview' | 'commercial' | 'documents' | 'tickets';
    activities?: ActivityRow[];
    products?: CrmLookups['products'];
    projects?: CrmLookups['projects'];
    customFields?: Record<string, string | number | boolean | null>;
};

const label = (value: string) => value.replace(/_/g, ' ').replace(/^\w/, (c) => c.toUpperCase());
const day = (value?: string | null) => (value ? value.slice(0, 10) : '—');

function formatMoney(amount?: number | string | null, currency?: string | null): string {
    if (amount === null || amount === undefined || amount === '') {
        return '—';
    }
    const numeric = Number(amount);
    if (Number.isNaN(numeric)) {
        return '—';
    }
    const code = (currency || 'ETB').toUpperCase();

    return `${code} ${numeric.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
}

function formatSize(bytes: number | null): string {
    if (bytes == null) {
        return '—';
    }
    if (bytes < 1024) {
        return `${bytes} B`;
    }
    if (bytes < 1024 * 1024) {
        return `${(bytes / 1024).toFixed(1)} KB`;
    }

    return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

function DocumentUpload({ customerId }: { customerId: number }) {
    const form = useForm<{ file: File | null }>({ file: null });
    const [inputKey, setInputKey] = useState(0);

    function submit(event: FormEvent) {
        event.preventDefault();

        if (!form.data.file) {
            return;
        }

        form.post(`/crm/customers/${customerId}/documents`, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                setInputKey((key) => key + 1);
            },
        });
    }

    return (
        <form onSubmit={submit} className="mt-4 flex flex-wrap items-center justify-between gap-4 rounded-xl border border-dashed border-border bg-(--ait-card-header-well) p-4">
            <div className="flex flex-col gap-1">
                <span className="text-xs font-semibold text-foreground">Upload attachment or contract</span>
                <input
                    key={inputKey}
                    type="file"
                    aria-label="Document file"
                    onChange={(e) => form.setData('file', e.target.files?.[0] ?? null)}
                    className="text-xs text-muted-foreground file:mr-3 file:rounded-lg file:border file:border-border file:bg-card file:px-3 file:py-1 file:text-xs file:font-semibold file:text-foreground hover:file:bg-muted"
                />
                {form.errors.file && <p className="text-xs font-medium text-destructive">{form.errors.file}</p>}
                <p className="text-[11px] text-muted-foreground">PDF, Word, or images up to 10 MB.</p>
            </div>
            <Button type="submit" variant="primary" size="sm" loading={form.processing} disabled={!form.data.file}>
                <Upload className="size-3.5 mr-1" />
                Upload document
            </Button>
        </form>
    );
}

function ServiceForm({ customerId, products }: { customerId: number; products: NonNullable<CrmLookups['products']> }) {
    const form = useForm({
        product_id: '',
        product_plan_id: '',
        status: 'active',
        billing_cycle: 'monthly',
        starts_on: '',
        ends_on: '',
        next_billing_date: '',
        unit_price: '',
        quantity: '1',
        currency_code: 'ETB',
        contract_reference: '',
        notes: '',
    });
    const { data, setData, errors, processing } = form;

    const selectedProduct = products.find((product) => String(product.id) === data.product_id);
    const availablePlans = selectedProduct?.plans ?? [];

    function handleProductChange(productId: string) {
        const selected = products.find((product) => String(product.id) === productId);
        setData((prev) => ({
            ...prev,
            product_id: productId,
            product_plan_id: '',
            unit_price: selected?.unit_price != null ? String(selected.unit_price) : prev.unit_price,
            currency_code: selected?.currency ? selected.currency.toUpperCase() : prev.currency_code,
        }));
    }

    function handlePlanChange(planId: string) {
        const plan = availablePlans.find((item) => String(item.id) === planId);
        setData((prev) => ({
            ...prev,
            product_plan_id: planId,
            unit_price: plan ? String(plan.unit_price) : prev.unit_price,
            currency_code: plan?.currency ? plan.currency.toUpperCase() : prev.currency_code,
            billing_cycle: plan?.billing_cycle || prev.billing_cycle,
        }));
    }

    function submit(event: FormEvent) {
        event.preventDefault();
        form.post(`/crm/customers/${customerId}/services`, {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    }

    return (
        <form
            onSubmit={submit}
            className="mt-4 space-y-4 rounded-xl border border-border bg-(--ait-card-header-well) p-4"
        >
            <h4 className="text-xs font-bold uppercase tracking-[0.06em] text-foreground">
                Add Contracted Service
            </h4>
            <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-4">
                <FormField
                    label="Service"
                    htmlFor="service_product_id"
                    error={errors.product_id}
                    required
                >
                    <SearchableSelect
                        id="service_product_id"
                        value={data.product_id}
                        onChange={handleProductChange}
                        hasError={!!errors.product_id}
                        options={
                            products.map((product) => ({ value: String(product.id), label: product.name }))
                        }
                    />
                </FormField>
                {availablePlans.length > 0 && (
                    <FormField
                        label="Tier / Version"
                        htmlFor="service_product_plan_id"
                        error={errors.product_plan_id}
                    >
                        <Select
                            id="service_product_plan_id"
                            value={data.product_plan_id}
                            onChange={(e) => handlePlanChange(e.target.value)}
                        >
                            <option value="">Default (no tier)</option>
                            {availablePlans.map((plan) => (
                                <option key={plan.id} value={String(plan.id)}>
                                    {plan.name} — {plan.currency} {Number(plan.unit_price).toLocaleString()} ({label(plan.billing_cycle)})
                                </option>
                            ))}
                        </Select>
                    </FormField>
                )}
                <FormField
                    label="Status"
                    htmlFor="service_status"
                    error={errors.status}
                    required
                >
                    <Select
                        id="service_status"
                        value={data.status}
                        onChange={(e) => setData("status", e.target.value)}
                    >
                        <option value="active">Active</option>
                        <option value="pending">Pending</option>
                        <option value="suspended">Suspended</option>
                        <option value="expired">Expired</option>
                        <option value="cancelled">Cancelled</option>
                    </Select>
                </FormField>
                <FormField
                    label="Starts on"
                    htmlFor="service_starts_on"
                    error={errors.starts_on}
                    required
                >
                    <Input
                        id="service_starts_on"
                        type="date"
                        value={data.starts_on}
                        onChange={(e) => setData("starts_on", e.target.value)}
                    />
                </FormField>
                <FormField
                    label="Ends on"
                    htmlFor="service_ends_on"
                    error={errors.ends_on}
                >
                    <Input
                        id="service_ends_on"
                        type="date"
                        value={data.ends_on}
                        onChange={(e) => setData("ends_on", e.target.value)}
                    />
                </FormField>
                <FormField
                    label="Contract value"
                    htmlFor="service_unit_price"
                    error={errors.unit_price}
                >
                    <Input
                        id="service_unit_price"
                        type="number"
                        step="0.01"
                        min="0"
                        value={data.unit_price}
                        onChange={(e) => setData("unit_price", e.target.value)}
                        placeholder="Defaults to catalog price"
                    />
                </FormField>
                <FormField
                    label="Currency"
                    htmlFor="service_currency_code"
                    error={errors.currency_code}
                >
                    <Input
                        id="service_currency_code"
                        maxLength={3}
                        value={data.currency_code}
                        onChange={(e) => setData("currency_code", e.target.value.toUpperCase())}
                        placeholder="ETB"
                    />
                </FormField>
                <FormField
                    label="Billing cycle"
                    htmlFor="service_billing_cycle"
                    error={errors.billing_cycle}
                    required
                >
                    <Select
                        id="service_billing_cycle"
                        value={data.billing_cycle}
                        onChange={(e) => setData("billing_cycle", e.target.value)}
                    >
                        <option value="monthly">Monthly (Rental)</option>
                        <option value="quarterly">Quarterly</option>
                        <option value="yearly">Yearly</option>
                        <option value="one_time">One-time (Sale)</option>
                    </Select>
                </FormField>
                <FormField
                    label="Quantity"
                    htmlFor="service_quantity"
                    error={errors.quantity}
                >
                    <Input
                        id="service_quantity"
                        type="number"
                        step="0.01"
                        min="0.01"
                        value={data.quantity}
                        onChange={(e) => setData("quantity", e.target.value)}
                        placeholder="1"
                    />
                </FormField>
                <FormField
                    label="Next billing date"
                    htmlFor="service_next_billing_date"
                    error={errors.next_billing_date}
                >
                    <Input
                        id="service_next_billing_date"
                        type="date"
                        value={data.next_billing_date}
                        onChange={(e) => setData("next_billing_date", e.target.value)}
                    />
                </FormField>
                <FormField
                    label="Contract ref"
                    htmlFor="service_contract_reference"
                    error={errors.contract_reference}
                >
                    <Input
                        id="service_contract_reference"
                        maxLength={100}
                        value={data.contract_reference}
                        onChange={(e) => setData("contract_reference", e.target.value)}
                        placeholder="Optional contract or PO reference"
                    />
                </FormField>
            </div>
            <div className="flex flex-wrap items-center justify-between gap-3">
                <FormField
                    label="Notes"
                    htmlFor="service_notes"
                    error={errors.notes}
                    className="flex-1 min-w-[240px]"
                >
                    <Input
                        id="service_notes"
                        value={data.notes}
                        onChange={(e) => setData("notes", e.target.value)}
                        placeholder="Optional contract notes or terms…"
                    />
                </FormField>
                <div className="pt-5">
                    <Button
                        type="submit"
                        variant="primary"
                        size="sm"
                        loading={processing}
                    >
                        <Plus className="size-3.5 mr-1" />
                        Add service
                    </Button>
                </div>
            </div>
        </form>
    );
}

function ProjectLinkForm({
    customerId,
    available,
}: {
    customerId: number;
    available: NonNullable<CrmLookups['projects']>;
}) {
    const form = useForm({ project_id: '' });

    function submit(event: FormEvent) {
        event.preventDefault();
        form.post(`/crm/customers/${customerId}/projects`, {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    }

    return (
        <form
            onSubmit={submit}
            className="mt-4 flex flex-wrap items-end gap-3 rounded-xl border border-border bg-(--ait-card-header-well) p-4"
        >
            <FormField
                label="Link an Operations Project"
                htmlFor="link_project_id"
                error={form.errors.project_id}
                className="min-w-64 flex-1"
            >
                <SearchableSelect
                    id="link_project_id"
                    value={form.data.project_id}
                    onChange={(e) => form.setData("project_id", e)}
                    hasError={!!form.errors.project_id}
                    options={available.map((project) => ({ value: String(project.id), label: project.project_number ? `${project.project_number} — ${project.name}` : project.name }))}
                />
            </FormField>
            <Button
                type="submit"
                variant="primary"
                size="sm"
                loading={form.processing}
                disabled={!form.data.project_id}
            >
                <Plus className="size-3.5 mr-1" />
                Link project
            </Button>
        </form>
    );
}

export default function CustomersShow({
    customer,
    displayName,
    section = 'overview',
    activities = [],
    products = [],
    projects = [],
    customFields = {},
}: Props) {
    const title = displayName ?? customer.number;
    const status = typeof customer.status === 'string' ? customer.status : 'active';
    const ownerName = typeof customer.owner === 'string' ? customer.owner : customer.owner?.name;

    const tickets = customer.tickets ?? [];
    const documents = customer.documents ?? [];
    const services = customer.contracted_services ?? [];
    const linked = customer.projects ?? [];
    const opportunities = customer.opportunities ?? [];
    const linkedIds = new Set(linked.map((project) => project.id));
    const availableProjects = projects.filter((project) => !linkedIds.has(project.id));

    const activeSection = section || 'overview';

    const tabs: DetailTab[] = [
        { key: 'overview', label: 'Overview & Activity', href: `/crm/customers/${customer.id}` },
        {
            key: 'commercial',
            label: 'Commercial & Projects',
            count: opportunities.length + services.length + linked.length,
            href: `/crm/customers/${customer.id}/commercial`,
        },
        { key: 'documents', label: 'Documents', count: documents.length, href: `/crm/customers/${customer.id}/documents` },
        { key: 'tickets', label: 'Tickets & SLA', count: tickets.length, href: `/crm/customers/${customer.id}/tickets` },
    ];

    return (
        <>
            <Head title={title} />

            <DetailHeader
                breadcrumbs={[
                    { label: 'CRM', href: '/crm/customers' },
                    { label: 'Customers', href: '/crm/customers' },
                    { label: title },
                ]}
                avatar={title}
                title={title}
                badges={
                    <>
                        <StatusBadge status={status} label={status} />
                        <span className="inline-flex items-center gap-1.5 rounded-full border border-primary/20 bg-primary/5 px-2.5 py-0.5 text-xs font-semibold text-primary">
                            <span className="size-1.5 rounded-full bg-primary" aria-hidden />
                            {customer.party_type === 'individual' ? 'Individual Customer' : 'Organizational Customer'}
                        </span>
                        {customer.customer_since && (
                            <span className="inline-flex items-center rounded-full border border-border bg-card px-2.5 py-0.5 text-xs font-medium text-muted-foreground">
                                Since {customer.customer_since}
                            </span>
                        )}
                    </>
                }
                meta={
                    <div className="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-[#5B6B86]">
                        <span className="font-mono font-semibold text-[#0A1F44]">{customer.number}</span>
                        <span>•</span>
                        <span>
                            Owner: <strong className="font-semibold text-[#0A1F44]">{ownerName ?? 'Unassigned'}</strong>
                        </span>
                        {customer.organization && (
                            <>
                                <span>•</span>
                                <span>
                                    Org: <Link href={`/crm/organizations/${customer.organization.id}`} className="font-semibold text-primary hover:underline">{customer.organization.name}</Link>
                                </span>
                            </>
                        )}
                    </div>
                }
                actions={
                    <div className="flex flex-wrap items-center gap-2">
                        <ButtonLink
                            href={`/crm/activities/create?type=meeting&related_type=customer&related_id=${customer.id}`}
                            variant="outline"
                        >
                            Schedule Meeting
                        </ButtonLink>
                        <ButtonLink
                            href={`/crm/leads/create?entry_mode=existing_customer&customer_id=${customer.id}`}
                            variant="outline"
                        >
                            <UserPlus className="size-3.5 mr-1" />
                            Add Lead
                        </ButtonLink>
                        <ButtonLink href={`/crm/customers/${customer.id}/edit`} variant="secondary">
                            <Pencil className="size-3.5 mr-1" />
                            Edit
                        </ButtonLink>
                        <ButtonLink href="/crm/customers" variant="outline">
                            <ArrowLeft className="size-3.5 mr-1" />
                            Back
                        </ButtonLink>
                    </div>
                }
                tabs={tabs}
                activeTab={activeSection}
            />

            <FlashMessage />

            <div className="mt-6 space-y-6">
                {activeSection === 'overview' && (
                    <div className="grid gap-6 lg:grid-cols-3">
                        <div className="space-y-6 lg:col-span-2">
                            <SectionCard
                                title="Customer details"
                                subtitle="Account identification, status, and assignment"
                            >
                                <DefinitionList
                                    items={[
                                        { label: 'Customer number', value: <span className="font-mono font-bold text-foreground">{customer.number}</span> },
                                        { label: 'Account status', value: <StatusBadge status={status} label={status} /> },
                                        { label: 'Party type', value: customer.party_type === 'individual' ? 'Individual' : 'Organization' },
                                        { label: 'Customer since', value: customer.customer_since ?? '—' },
                                        { label: 'Account owner', value: ownerName ?? 'Unassigned' },
                                    ]}
                                />
                            </SectionCard>

                            {Object.keys(customFields).length > 0 && (
                                <SectionCard title="Custom fields" subtitle="User-defined attributes">
                                    <DefinitionList items={Object.entries(customFields).map(([label, value]) => ({ label, value: String(value ?? '—') }))} />
                                </SectionCard>
                            )}

                            <SectionCard
                                title="Recent Activities & Touchpoints"
                                subtitle="Interaction timeline with this customer"
                                actions={
                                    <ButtonLink
                                        href={`/crm/activities/create?type=note&related_type=customer&related_id=${customer.id}`}
                                        variant="outline"
                                        size="sm"
                                    >
                                        Log Activity
                                    </ButtonLink>
                                }
                            >
                                <RelatedActivities activities={activities} relatedType="customer" relatedId={customer.id} />
                            </SectionCard>

                            <AuditHistory type="customer" id={customer.id} />
                        </div>

                        <div className="space-y-6">
                            <SectionCard title="Contact & Entity Links">
                                <DefinitionList
                                    items={[
                                        {
                                            label: 'Organization',
                                            value: customer.organization ? (
                                                <Link
                                                    href={`/crm/organizations/${customer.organization.id}`}
                                                    className="font-semibold text-primary hover:underline"
                                                >
                                                    {customer.organization.name}
                                                </Link>
                                            ) : (
                                                '—'
                                            ),
                                        },
                                        {
                                            label: 'Primary contact',
                                            value: customer.contact
                                                ? fullName(customer.contact.first_name, customer.contact.last_name)
                                                : '—',
                                        },
                                        { label: 'Contact email', value: customer.contact?.email ?? '—' },
                                        { label: 'Contact phone', value: customer.contact?.phone ?? '—' },
                                    ]}
                                />
                            </SectionCard>

                            {customer.notes && (
                                <SectionCard title="Account Notes">
                                    <p className="whitespace-pre-line text-sm text-foreground">{customer.notes}</p>
                                </SectionCard>
                            )}
                        </div>
                    </div>
                )}

                {activeSection === 'commercial' && (
                    <div className="space-y-6">
                        <SectionCard
                            title="Opportunities"
                            subtitle="Active and won/lost pipeline deals"
                            actions={
                                <ButtonLink
                                    href={`/crm/opportunities/create?customer_id=${customer.id}`}
                                    variant="outline"
                                    size="sm"
                                    className="gap-1.5"
                                >
                                    <Plus className="size-3.5" />
                                    <span>New Opportunity</span>
                                </ButtonLink>
                            }
                        >
                            {opportunities.length === 0 ? (
                                <div className="rounded-xl border border-dashed border-border p-6 text-center text-xs text-muted-foreground">
                                    No opportunities associated with this customer yet.
                                </div>
                            ) : (
                                <div className="overflow-x-auto rounded-xl border border-border">
                                    <table className="w-full text-left text-sm">
                                        <thead className="border-b border-border bg-(--ait-card-header-well) text-[11px] font-bold uppercase tracking-[0.06em] text-muted-foreground">
                                            <tr>
                                                <th className="py-3 px-4">Opportunity</th>
                                                <th className="py-3 px-4">Stage</th>
                                                <th className="py-3 px-4 text-right">Estimated Amount</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-border bg-card">
                                            {opportunities.map((opp) => (
                                                <tr key={opp.id} className="hover:bg-muted/40 transition-colors">
                                                    <td className="py-3 px-4">
                                                        <Link
                                                            href={`/crm/opportunities/${opp.id}`}
                                                            className="font-semibold text-primary hover:underline"
                                                        >
                                                            {opp.number} — {opp.name}
                                                        </Link>
                                                    </td>
                                                    <td className="py-3 px-4">
                                                        <span className="inline-flex items-center rounded-full border border-primary/20 bg-primary/5 px-2.5 py-0.5 text-xs font-semibold text-primary">
                                                            {opp.stage?.name ?? '—'}
                                                        </span>
                                                    </td>
                                                    <td className="py-3 px-4 text-right font-mono font-semibold text-foreground">
                                                        {opp.currency ?? 'ETB'} {Number(opp.estimated_amount ?? 0).toLocaleString()}
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            )}
                        </SectionCard>

                        <SectionCard
                            title="Contracted Services"
                            subtitle="Current and historical service subscriptions"
                        >
                            {services.length === 0 ? (
                                <div className="rounded-xl border border-dashed border-border p-6 text-center text-xs text-muted-foreground">
                                    No contracted services configured for this account.
                                </div>
                            ) : (
                                <div className="overflow-x-auto rounded-xl border border-border">
                                    <table className="w-full text-left text-sm">
                                        <thead className="border-b border-border bg-(--ait-card-header-well) text-[11px] font-bold uppercase tracking-[0.06em] text-muted-foreground">
                                            <tr>
                                                <th className="py-3 px-4">Service</th>
                                                <th className="py-3 px-4">Billing</th>
                                                <th className="py-3 px-4">Value</th>
                                                <th className="py-3 px-4">Duration</th>
                                                <th className="py-3 px-4">Status</th>
                                                <th className="py-3 px-4">Notes</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-border bg-card">
                                            {services.map((srv) => (
                                                <tr key={srv.id} className="hover:bg-muted/40 transition-colors">
                                                    <td className="py-3 px-4">
                                                        <div className="font-semibold text-foreground">
                                                            {srv.product?.name ?? 'Service'}
                                                            {srv.plan_name && (
                                                                <span className="ml-1.5 inline-flex items-center rounded-full bg-primary/10 px-2 py-0.5 text-[10px] font-semibold text-primary">
                                                                    {srv.plan_name}
                                                                </span>
                                                            )}
                                                        </div>
                                                        {srv.contract_reference && (
                                                            <div className="text-[11px] font-mono text-muted-foreground">
                                                                Ref: {srv.contract_reference}
                                                            </div>
                                                        )}
                                                    </td>
                                                    <td className="py-3 px-4 text-xs text-muted-foreground whitespace-nowrap">
                                                        <div className="font-semibold text-foreground">
                                                            {label(srv.billing_cycle || 'one_time')}
                                                            {srv.quantity && Number(srv.quantity) !== 1 ? ` × ${Number(srv.quantity)}` : ''}
                                                        </div>
                                                        {srv.next_billing_date && (
                                                            <div className="text-[11px] font-mono text-muted-foreground">
                                                                Next: {day(srv.next_billing_date)}
                                                            </div>
                                                        )}
                                                    </td>
                                                    <td className="py-3 px-4 text-xs font-mono font-semibold text-foreground whitespace-nowrap">
                                                        {formatMoney(srv.unit_price, srv.currency_code)}
                                                    </td>
                                                    <td className="py-3 px-4 text-xs font-mono text-muted-foreground">
                                                        {day(srv.starts_on)} → {day(srv.ends_on)}
                                                    </td>
                                                    <td className="py-3 px-4">
                                                        <StatusBadge status={srv.status} label={label(srv.status)} />
                                                    </td>
                                                    <td className="py-3 px-4 text-xs text-muted-foreground">
                                                        {srv.notes || '—'}
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            )}
                            <ServiceForm customerId={customer.id} products={products} />
                        </SectionCard>

                        <SectionCard
                            title="Linked Operations Projects"
                            subtitle="Host ERP projects connected to this customer"
                        >
                            {linked.length === 0 ? (
                                <div className="rounded-xl border border-dashed border-border p-6 text-center text-xs text-muted-foreground">
                                    No host projects linked to this customer yet.
                                </div>
                            ) : (
                                <div className="overflow-x-auto rounded-xl border border-border">
                                    <table className="w-full text-left text-sm">
                                        <thead className="border-b border-border bg-(--ait-card-header-well) text-[11px] font-bold uppercase tracking-[0.06em] text-muted-foreground">
                                            <tr>
                                                <th className="py-3 px-4">Project</th>
                                                <th className="py-3 px-4">Status</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-border bg-card">
                                            {linked.map((proj) => (
                                                <tr key={proj.id} className="hover:bg-muted/40 transition-colors">
                                                    <td className="py-3 px-4">
                                                        <Link
                                                            href={`/projects/${proj.id}`}
                                                            className="font-semibold text-primary hover:underline"
                                                        >
                                                            {proj.project_number ? `${proj.project_number} — ` : ''}{proj.name}
                                                        </Link>
                                                    </td>
                                                    <td className="py-3 px-4">
                                                        {proj.status ? (
                                                            <StatusBadge status={proj.status} label={label(proj.status)} />
                                                        ) : (
                                                            '—'
                                                        )}
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            )}
                            <ProjectLinkForm customerId={customer.id} available={availableProjects} />
                        </SectionCard>
                    </div>
                )}

                {activeSection === 'documents' && (
                    <SectionCard
                        title="Customer Documents"
                        subtitle="Contracts, attachments, and customer records"
                    >
                        {documents.length === 0 ? (
                            <div className="rounded-xl border border-dashed border-border p-8 text-center">
                                <FileText className="mx-auto size-9 text-muted-foreground/60 mb-2" />
                                <h3 className="text-sm font-semibold text-foreground">No documents uploaded</h3>
                                <p className="mt-1 text-xs text-muted-foreground">Upload service agreements, KYC documents, or proposal PDFs.</p>
                            </div>
                        ) : (
                            <div className="overflow-x-auto rounded-xl border border-border">
                                <table className="w-full text-left text-sm">
                                    <thead className="border-b border-border bg-(--ait-card-header-well) text-[11px] font-bold uppercase tracking-[0.06em] text-muted-foreground">
                                        <tr>
                                            <th className="py-3 px-4">Filename</th>
                                            <th className="py-3 px-4">Size</th>
                                            <th className="py-3 px-4">Uploaded by</th>
                                            <th className="py-3 px-4 text-right">Date</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-border bg-card">
                                        {documents.map((doc) => (
                                            <tr key={doc.id} className="hover:bg-muted/40 transition-colors">
                                                <td className="py-3 px-4">
                                                    <a
                                                        href={`/crm/customers/${customer.id}/documents/${doc.id}`}
                                                        className="font-semibold text-primary hover:underline"
                                                    >
                                                        {doc.original_filename}
                                                    </a>
                                                </td>
                                                <td className="py-3 px-4 text-xs font-mono text-muted-foreground">
                                                    {formatSize(doc.size_bytes)}
                                                </td>
                                                <td className="py-3 px-4 text-xs text-foreground">
                                                    {doc.uploader?.name ?? 'System'}
                                                </td>
                                                <td className="py-3 px-4 text-right text-xs text-muted-foreground">
                                                    {day(doc.created_at)}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                        <DocumentUpload customerId={customer.id} />
                    </SectionCard>
                )}

                {activeSection === 'tickets' && (
                    <SectionCard
                        title="Support & Operational Tickets"
                        subtitle="Helpdesk inquiries and SLA tracking for this customer"
                        actions={
                            <ButtonLink
                                href={`/crm/tickets/create?customer_id=${customer.id}`}
                                variant="primary"
                                size="sm"
                                className="gap-1.5"
                            >
                                <Plus className="size-3.5" />
                                <span>New Ticket</span>
                            </ButtonLink>
                        }
                    >
                        {tickets.length === 0 ? (
                            <div className="rounded-xl border border-dashed border-border p-8 text-center">
                                <LifeBuoy className="mx-auto size-9 text-muted-foreground/60 mb-2" />
                                <h3 className="text-sm font-semibold text-foreground">No tickets logged</h3>
                                <p className="mt-1 text-xs text-muted-foreground">Customer has no open or past support tickets.</p>
                            </div>
                        ) : (
                            <div className="overflow-x-auto rounded-xl border border-border">
                                <table className="w-full text-left text-sm">
                                    <thead className="border-b border-border bg-(--ait-card-header-well) text-[11px] font-bold uppercase tracking-[0.06em] text-muted-foreground">
                                        <tr>
                                            <th className="py-3 px-4">Ticket</th>
                                            <th className="py-3 px-4">SLA Status</th>
                                            <th className="py-3 px-4">Priority</th>
                                            <th className="py-3 px-4">Status</th>
                                            <th className="py-3 px-4 text-right">Action</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-border bg-card">
                                        {tickets.map((t) => (
                                            <tr key={t.id} className="hover:bg-muted/40 transition-colors">
                                                <td className="py-3 px-4">
                                                    <div className="flex items-center gap-2">
                                                        <Link
                                                            href={`/crm/tickets/${t.id}`}
                                                            className="font-semibold text-primary hover:underline"
                                                        >
                                                            {t.ticket_number} — {t.title}
                                                        </Link>
                                                        {t.crm_meta?.channel && (
                                                            <span className="rounded bg-muted px-1.5 py-0.5 text-[10px] font-bold uppercase text-muted-foreground">
                                                                {t.crm_meta.channel}
                                                            </span>
                                                        )}
                                                    </div>
                                                    {t.crm_meta?.contact && (
                                                        <div className="text-xs text-muted-foreground mt-0.5">
                                                            Contact: {t.crm_meta.contact.name}
                                                        </div>
                                                    )}
                                                </td>
                                                <td className="py-3 px-4">
                                                    {t.crm_meta && (
                                                        t.crm_meta.first_response_at ? (
                                                            <span className="inline-flex items-center rounded-full bg-emerald-50 border border-emerald-200 px-2.5 py-0.5 text-xs font-semibold text-emerald-700">
                                                                Responded
                                                            </span>
                                                        ) : t.crm_meta.is_sla_breached ? (
                                                            <span className="inline-flex items-center rounded-full bg-rose-50 border border-rose-200 px-2.5 py-0.5 text-xs font-semibold text-rose-700">
                                                                SLA Breached
                                                            </span>
                                                        ) : (
                                                            <span className="inline-flex items-center rounded-full bg-blue-50 border border-blue-200 px-2.5 py-0.5 text-xs font-semibold text-blue-700">
                                                                Pending SLA
                                                            </span>
                                                        )
                                                    )}
                                                </td>
                                                <td className="py-3 px-4">
                                                    <span className="text-xs font-medium capitalize text-muted-foreground">{label(t.priority)}</span>
                                                </td>
                                                <td className="py-3 px-4">
                                                    <StatusBadge status={t.status} label={label(t.status)} />
                                                </td>
                                                <td className="py-3 px-4 text-right">
                                                    <Link
                                                        href={`/crm/tickets/${t.id}`}
                                                        className="text-xs font-semibold text-primary hover:underline"
                                                    >
                                                        View →
                                                    </Link>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </SectionCard>
                )}
            </div>
        </>
    );
}

CustomersShow.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
