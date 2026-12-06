import { Head, useForm } from '@inertiajs/react';
import { useState, useEffect, type FormEvent, type ReactNode } from 'react';
import CustomFieldsForm from '../../../components/crm/custom-fields-form';
import OpportunityLines, { type Product } from '../../../components/crm/opportunity-lines';
import PageHeader from '../../../components/common/page-header';
import FormSection from '../../../components/crm/form-section';
import Button from '../../../components/ui/button';
import ButtonLink from '../../../components/ui/button-link';
import FormField from '../../../components/ui/form-field';
import Input from '../../../components/ui/input';
import Textarea from '../../../components/ui/textarea';
import ValidationSummary from '../../../components/ui/validation-summary';
import { SearchableSelect } from '../../../components/common/searchable-select';
import AppLayout from '../../../layouts/app-layout';
import type { FieldDefinition, OpportunityLine, Option } from '../../../types/crm';

type DuplicateResult = {
    type: 'contact' | 'organization' | 'customer';
    id: number;
    name: string;
    email?: string;
    phone?: string;
    label: string;
};

type Props = {
    sources: Option[];
    campaigns?: { id: number; name: string; number: string; code?: string }[];
    users: Option[];
    organizationalUnits?: Option[];
    can_assign?: boolean;
    can_create_organization?: boolean;
    organizations?: { id: number; name: string }[];
    contacts?: { id: number; first_name: string; last_name: string; email?: string; organization_id?: number | null }[];
    customers?: { id: number; number: string; party_type: string; organization?: { name: string }; contact?: { first_name: string; last_name: string } }[];
    fieldDefinitions?: FieldDefinition[];
    products?: Product[];
    initial?: {
        entry_mode?: string;
        contact_id?: string | number;
        organization_id?: string | number;
        customer_id?: string | number;
        campaign_id?: string | number;
    };
};

export default function LeadsCreate({
    sources = [],
    campaigns = [],
    users = [],
    organizationalUnits = [],
    can_assign = false,
    can_create_organization = false,
    organizations = [],
    contacts = [],
    customers = [],
    fieldDefinitions = [],
    products = [],
    initial = {},
}: Props) {
    const defaultMode = (initial.entry_mode as any) || (initial.customer_id ? 'existing_customer' : initial.organization_id ? 'existing_organization' : initial.contact_id ? 'existing_contact' : 'new_person');

    const form = useForm({
        entry_mode: defaultMode,
        first_name: '',
        last_name: '',
        company_name: '',
        email: '',
        phone: '',
        title: '',
        source_id: sources[0]?.id ? String(sources[0].id) : '',
        campaign_id: initial.campaign_id ? String(initial.campaign_id) : '',
        owner_id: '',
        assigned_to_id: '',
        organizational_unit_id: '',
        notes: '',
        organization_id: initial.organization_id ? String(initial.organization_id) : '',
        create_organization_now: false,
        organization_name: '',
        organization_email: '',
        organization_phone: '',
        contact_id: initial.contact_id ? String(initial.contact_id) : '',
        customer_id: initial.customer_id ? String(initial.customer_id) : '',
        link_contact_to_organization: false,
        confirm_duplicate: false,
        budget_min: '',
        budget_max: '',
        line_items: [] as OpportunityLine[],
        custom_fields: {} as Record<string, any>,
    });

    const { data, setData, post, processing, errors } = form;

    const [duplicates, setDuplicates] = useState<DuplicateResult[]>([]);
    const [exactWarnings, setExactWarnings] = useState<any[]>([]);
    const [searching, setSearching] = useState(false);

    // Live duplicate search debounced
    useEffect(() => {
        const queryTerm = data.email || data.phone || data.first_name || data.company_name;
        if (!queryTerm || queryTerm.length < 2) {
            setDuplicates([]);
            setExactWarnings([]);
            return;
        }

        const timer = setTimeout(() => {
            setSearching(true);
            const params = new URLSearchParams();
            if (data.email) params.set('email', data.email);
            if (data.phone) params.set('phone', data.phone);
            if (data.company_name) params.set('company', data.company_name);
            if (data.first_name) params.set('q', `${data.first_name} ${data.last_name}`.trim());

            fetch(`/crm/leads/check-duplicates?${params.toString()}`)
                .then((res) => res.json())
                .then((json) => {
                    setDuplicates(json.results || []);
                    setExactWarnings(json.exact_matches || []);
                })
                .catch(() => { })
                .finally(() => setSearching(false));
        }, 400);

        return () => clearTimeout(timer);
    }, [data.email, data.phone, data.first_name, data.last_name, data.company_name]);

    // Filter contacts if organization is selected
    const filteredContacts = data.organization_id
        ? contacts.filter((c) => String(c.organization_id) === String(data.organization_id))
        : contacts;

    // Inline organization creation only exists in the new_person branch of LeadIntakeService,
    // so drop those fields when the user switches to another intake mode.
    function selectEntryMode(mode: string) {
        const keep = mode === 'new_person';
        setData((prev) => ({
            ...prev,
            entry_mode: mode,
            create_organization_now: keep ? prev.create_organization_now : false,
            organization_name: keep ? prev.organization_name : '',
            organization_email: keep ? prev.organization_email : '',
            organization_phone: keep ? prev.organization_phone : '',
        }));
    }

    function submit(e: FormEvent) {
        e.preventDefault();
        post('/crm/leads');
    }

    return (
        <>
            <Head title="New lead" />
            <PageHeader
                breadcrumbs={[{ label: 'CRM' }, { label: 'Leads', href: '/crm/leads' }, { label: 'New lead' }]}
                title="New lead"
                description="Capture inbound prospect inquiries and tie directly to CRM records."
            />

            <form onSubmit={submit} className="w-full space-y-6">
                <ValidationSummary errors={errors} />

                {/* Entry Mode Selector Tabs */}
                <div className="rounded-2xl border border-border bg-card p-4">
                    <label className="text-xs font-semibold uppercase tracking-wider text-muted-foreground">
                        Intake Mode
                    </label>
                    <div className="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-4">
                        {[
                            { id: 'new_person', label: 'A. New Person' },
                            { id: 'existing_contact', label: 'B. Existing Contact' },
                            { id: 'existing_organization', label: 'C. Existing Org' },
                            { id: 'existing_customer', label: 'D. Existing Customer' },
                        ].map((mode) => (
                            <button
                                key={mode.id}
                                type="button"
                                onClick={() => selectEntryMode(mode.id)}
                                className={`rounded-xl border px-3 py-2 text-xs font-medium transition-all ${data.entry_mode === mode.id
                                    ? 'border-primary bg-primary/10 text-primary font-semibold shadow-xs'
                                    : 'border-border bg-muted/40 text-muted-foreground hover:bg-muted'
                                    }`}
                            >
                                {mode.label}
                            </button>
                        ))}
                    </div>
                </div>

                {/* Exact duplicate warnings, or a server-side duplicate rejection */}
                {(exactWarnings.length > 0 || errors.confirm_duplicate) && (
                    <div className="rounded-2xl border border-red-500/30 bg-gray-500/10 p-4 text-sm text-red-700 dark:text-red-400">
                        <div className="font-semibold flex items-center gap-2">
                            <span>⚠️ Existing Match Found:</span>
                        </div>
                        <ul className="mt-2 list-inside list-disc space-y-1">
                            {exactWarnings.map((w, idx) => (
                                <li key={idx}>{w.message}</li>
                            ))}
                            {errors.confirm_duplicate && <li>{errors.confirm_duplicate}</li>}
                        </ul>
                        <div className="mt-3 flex items-center gap-2">
                            <label className="flex items-center gap-2 text-xs font-medium cursor-pointer">
                                <input
                                    type="checkbox"
                                    checked={data.confirm_duplicate}
                                    onChange={(e) => setData('confirm_duplicate', e.target.checked)}
                                    className="rounded border-border"
                                />
                                Proceed and create new lead anyway
                            </label>
                        </div>
                    </div>
                )}

                {/* Live duplicate / related suggestions */}
                {duplicates.length > 0 && (
                    <div className="rounded-2xl border border-blue-500/20 bg-blue-500/5 p-4 text-xs">
                        <div className="font-medium text-blue-600 dark:text-blue-400 mb-2">
                            Related CRM Records Found ({duplicates.length})
                        </div>
                        <div className="flex flex-wrap gap-2">
                            {duplicates.map((item, idx) => (
                                <button
                                    key={idx}
                                    type="button"
                                    onClick={() => {
                                        if (item.type === 'contact') {
                                            setData((prev) => ({
                                                ...prev,
                                                entry_mode: 'existing_contact',
                                                contact_id: String(item.id),
                                            }));
                                        } else if (item.type === 'organization') {
                                            setData((prev) => ({
                                                ...prev,
                                                entry_mode: 'existing_organization',
                                                organization_id: String(item.id),
                                            }));
                                        } else if (item.type === 'customer') {
                                            setData((prev) => ({
                                                ...prev,
                                                entry_mode: 'existing_customer',
                                                customer_id: String(item.id),
                                            }));
                                        }
                                    }}
                                    className="rounded-lg border border-border bg-card px-2.5 py-1 text-left hover:border-primary transition-colors text-foreground"
                                >
                                    {item.label}
                                </button>
                            ))}
                        </div>
                    </div>
                )}

                {/* Mode D: Existing Customer */}
                {data.entry_mode === 'existing_customer' && (
                    <FormSection title="Customer Account Link">
                        <div className="grid gap-4 md:grid-cols-2">
                            <FormField label="Existing Customer Account" htmlFor="customer_id" error={errors.customer_id} required>
                                <SearchableSelect
                                    id="customer_id"
                                    options={customers.map((c) => {
                                        const name = c.party_type === 'organization'
                                            ? (c.organization?.name || 'Organization')
                                            : `${c.contact?.first_name ?? ''} ${c.contact?.last_name ?? ''}`.trim();
                                        return {
                                            value: String(c.id),
                                            label: `${c.number} — ${name}`,
                                            sublabel: c.party_type,
                                        };
                                    })}
                                    value={data.customer_id}
                                    onChange={(val) => setData('customer_id', val)}
                                    placeholder="Select a customer..."
                                    searchPlaceholder="Search customer accounts…"
                                    clearable
                                    hasError={!!errors.customer_id}
                                />
                            </FormField>
                        </div>
                    </FormSection>
                )}

                {/* Mode B: Existing Contact */}
                {data.entry_mode === 'existing_contact' && (
                    <FormSection title="Existing Contact Link">
                        <div className="grid gap-4 md:grid-cols-2">
                            <FormField label="Contact" htmlFor="contact_id" error={errors.contact_id} required>
                                <SearchableSelect
                                    id="contact_id"
                                    options={contacts.map((c) => ({
                                        value: String(c.id),
                                        label: `${c.first_name} ${c.last_name}`.trim(),
                                        sublabel: c.email || undefined,
                                    }))}
                                    value={data.contact_id}
                                    onChange={(val) => setData('contact_id', val)}
                                    placeholder="Select a contact..."
                                    searchPlaceholder="Search contacts…"
                                    clearable
                                    hasError={!!errors.contact_id}
                                />
                            </FormField>
                        </div>
                    </FormSection>
                )}

                {/* Mode C: Existing Organization */}
                {data.entry_mode === 'existing_organization' && (
                    <FormSection title="Organization & Contact">
                        <div className="grid gap-4 md:grid-cols-2">
                            <FormField label="Organization" htmlFor="organization_id" error={errors.organization_id} required>
                                <SearchableSelect
                                    id="organization_id"
                                    options={organizations.map((org) => ({
                                        value: String(org.id),
                                        label: org.name,
                                    }))}
                                    value={data.organization_id}
                                    onChange={(val) => {
                                        setData((prev) => ({
                                            ...prev,
                                            organization_id: val,
                                            contact_id: '',
                                        }));
                                    }}
                                    placeholder="Select an organization..."
                                    searchPlaceholder="Search organizations…"
                                    clearable
                                    hasError={!!errors.organization_id}
                                />
                            </FormField>
                            <FormField label="Contact Under This Org (Optional)" htmlFor="contact_id" error={errors.contact_id}>
                                <SearchableSelect
                                    id="contact_id"
                                    options={filteredContacts.map((c) => ({
                                        value: String(c.id),
                                        label: `${c.first_name} ${c.last_name}`.trim(),
                                        sublabel: c.email || undefined,
                                    }))}
                                    value={data.contact_id}
                                    onChange={(val) => setData('contact_id', val)}
                                    placeholder="Create new contact below, or select existing..."
                                    searchPlaceholder="Search contacts under this org…"
                                    clearable
                                    hasError={!!errors.contact_id}
                                />
                            </FormField>
                        </div>
                    </FormSection>
                )}

                {/* Contact Fields (Visible for New Person or when creating new contact under Org/Customer) */}
                {(data.entry_mode === 'new_person' || (data.entry_mode === 'existing_organization' && !data.contact_id)) && (
                    <FormSection title="Contact Information">
                        <div className="grid gap-4 md:grid-cols-2">
                            <FormField label="First name" htmlFor="first_name" error={errors.first_name} required>
                                <Input
                                    id="first_name"
                                    value={data.first_name}
                                    onChange={(e) => setData('first_name', e.target.value)}
                                    hasError={!!errors.first_name}
                                />
                            </FormField>
                            <FormField label="Last name" htmlFor="last_name" error={errors.last_name} required>
                                <Input
                                    id="last_name"
                                    value={data.last_name}
                                    onChange={(e) => setData('last_name', e.target.value)}
                                    hasError={!!errors.last_name}
                                />
                            </FormField>
                            <FormField label="Job Title" htmlFor="title" error={errors.title}>
                                <Input
                                    id="title"
                                    value={data.title}
                                    onChange={(e) => setData('title', e.target.value)}
                                    hasError={!!errors.title}
                                />
                            </FormField>
                            <FormField label="Company Name (Text)" htmlFor="company_name" error={errors.company_name}>
                                <Input
                                    id="company_name"
                                    value={data.company_name}
                                    onChange={(e) => setData('company_name', e.target.value)}
                                    hasError={!!errors.company_name}
                                    placeholder="Entered company name..."
                                />
                            </FormField>
                            <FormField label="Email" htmlFor="email" error={errors.email} required={!data.phone}>
                                <Input
                                    id="email"
                                    type="email"
                                    value={data.email}
                                    onChange={(e) => setData('email', e.target.value)}
                                    hasError={!!errors.email}
                                />
                            </FormField>
                            <FormField label="Phone" htmlFor="phone" error={errors.phone} required={!data.email}>
                                <Input
                                    id="phone"
                                    value={data.phone}
                                    onChange={(e) => setData('phone', e.target.value)}
                                    hasError={!!errors.phone}
                                />
                            </FormField>
                        </div>
                    </FormSection>
                )}

                {/* Inline organization creation (new person only) */}
                {data.entry_mode === 'new_person' && can_create_organization && (
                    <FormSection
                        title="Organization (Optional)"
                        description="Create a new organization record for this lead instead of linking an existing one."
                    >
                        <label className="flex w-fit cursor-pointer items-center gap-2 text-sm font-medium text-foreground">
                            <input
                                type="checkbox"
                                checked={data.create_organization_now}
                                onChange={(e) => {
                                    const checked = e.target.checked;
                                    setData((prev) => ({
                                        ...prev,
                                        create_organization_now: checked,
                                        organization_name: checked ? prev.organization_name : '',
                                        organization_email: checked ? prev.organization_email : '',
                                        organization_phone: checked ? prev.organization_phone : '',
                                    }));
                                }}
                                className="rounded border-border"
                            />
                            Create a new organization now
                        </label>

                        {data.create_organization_now && (
                            <div className="grid gap-4 md:grid-cols-2">
                                <FormField label="Organization name" htmlFor="organization_name" error={errors.organization_name} required>
                                    <Input
                                        id="organization_name"
                                        value={data.organization_name}
                                        onChange={(e) => setData('organization_name', e.target.value)}
                                        hasError={!!errors.organization_name}
                                    />
                                </FormField>
                                <FormField label="Organization email" htmlFor="organization_email" error={errors.organization_email}>
                                    <Input
                                        id="organization_email"
                                        type="email"
                                        value={data.organization_email}
                                        onChange={(e) => setData('organization_email', e.target.value)}
                                        hasError={!!errors.organization_email}
                                    />
                                </FormField>
                                <FormField label="Organization phone" htmlFor="organization_phone" error={errors.organization_phone}>
                                    <Input
                                        id="organization_phone"
                                        value={data.organization_phone}
                                        onChange={(e) => setData('organization_phone', e.target.value)}
                                        hasError={!!errors.organization_phone}
                                    />
                                </FormField>
                            </div>
                        )}
                    </FormSection>
                )}

                {/* Lead Sourcing & Budget */}
                <FormSection title="Sourcing & Budget">
                    <div className="grid gap-4 md:grid-cols-2">
                        <FormField label="Lead source" htmlFor="source_id" error={errors.source_id} required>
                            <SearchableSelect
                                id="source_id"
                                options={sources.map((s) => ({ value: String(s.id), label: s.name }))}
                                value={data.source_id}
                                onChange={(val) => setData('source_id', val)}
                                placeholder="Select source..."
                                searchPlaceholder="Search sources…"
                                hasError={!!errors.source_id}
                            />
                        </FormField>

                        <FormField label="Campaign (Optional)" htmlFor="campaign_id" error={errors.campaign_id}>
                            <SearchableSelect
                                id="campaign_id"
                                options={campaigns.map((c) => ({
                                    value: String(c.id),
                                    label: c.name,
                                    sublabel: c.number,
                                }))}
                                value={data.campaign_id}
                                onChange={(val) => setData('campaign_id', val)}
                                placeholder="None / Direct Inbound"
                                searchPlaceholder="Search campaigns…"
                                clearable
                                hasError={!!errors.campaign_id}
                            />
                        </FormField>

                        {can_assign && (
                            <>
                                <FormField label="Owner" htmlFor="owner_id" error={errors.owner_id}>
                                    <SearchableSelect
                                        id="owner_id"
                                        options={users.map((u) => ({ value: String(u.id), label: u.name }))}
                                        value={data.owner_id}
                                        onChange={(val) => setData('owner_id', val)}
                                        placeholder="Me"
                                        searchPlaceholder="Search users…"
                                        clearable
                                        hasError={!!errors.owner_id}
                                    />
                                </FormField>
                                <FormField label="Assign to (Optional)" htmlFor="assigned_to_id" error={errors.assigned_to_id}>
                                    <SearchableSelect
                                        id="assigned_to_id"
                                        options={users.map((u) => ({ value: String(u.id), label: u.name }))}
                                        value={data.assigned_to_id}
                                        onChange={(val) => setData('assigned_to_id', val)}
                                        placeholder="Auto / Unassigned"
                                        searchPlaceholder="Search users…"
                                        clearable
                                        hasError={!!errors.assigned_to_id}
                                    />
                                </FormField>
                                {organizationalUnits.length > 0 && (
                                    <FormField label="Responsible team (Optional)" htmlFor="organizational_unit_id" error={errors.organizational_unit_id}>
                                        <SearchableSelect
                                            id="organizational_unit_id"
                                            options={organizationalUnits.map((unit) => ({ value: String(unit.id), label: unit.name }))}
                                            value={data.organizational_unit_id}
                                            onChange={(val) => setData('organizational_unit_id', val)}
                                            placeholder="Auto (from owner)"
                                            searchPlaceholder="Search teams…"
                                            clearable
                                            hasError={!!errors.organizational_unit_id}
                                        />
                                    </FormField>
                                )}
                            </>
                        )}
                        <FormField label="Budget Min ($)" htmlFor="budget_min" error={errors.budget_min}>
                            <Input
                                id="budget_min"
                                type="number"
                                value={data.budget_min}
                                onChange={(e) => setData('budget_min', e.target.value)}
                                hasError={!!errors.budget_min}
                            />
                        </FormField>
                        <FormField label="Budget Max ($)" htmlFor="budget_max" error={errors.budget_max}>
                            <Input
                                id="budget_max"
                                type="number"
                                value={data.budget_max}
                                onChange={(e) => setData('budget_max', e.target.value)}
                                hasError={!!errors.budget_max}
                            />
                        </FormField>
                    </div>
                </FormSection>

                {/* Notes */}
                <FormSection title="Notes & Inquiry Details">
                    <FormField label="Notes" htmlFor="notes" error={errors.notes}>
                        <Textarea
                            id="notes"
                            value={data.notes}
                            onChange={(e) => setData('notes', e.target.value)}
                            hasError={!!errors.notes}
                            rows={4}
                        />
                    </FormField>
                </FormSection>

                {/* Products of interest */}
                {products.length > 0 && (
                    <FormSection title="Products of interest">
                        <OpportunityLines items={data.line_items} products={products} onChange={(line_items) => setData('line_items', line_items)} />
                        {errors.line_items && <p className="text-sm text-destructive">{errors.line_items}</p>}
                    </FormSection>
                )}

                {/* Custom Fields */}
                <FormSection title="Custom Fields">
                    <CustomFieldsForm
                        entityType="lead"
                        definitions={fieldDefinitions}
                        values={data.custom_fields}
                        errors={errors}
                        onChange={(key, value) => setData('custom_fields', { ...data.custom_fields, [key]: value })}
                    />
                </FormSection>

                <div className="flex items-center justify-end gap-3 pt-4">
                    <ButtonLink href="/crm/leads" variant="secondary">
                        Cancel
                    </ButtonLink>
                    <Button type="submit" loading={processing}>
                        Create Lead
                    </Button>
                </div>
            </form>
        </>
    );
}

LeadsCreate.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
