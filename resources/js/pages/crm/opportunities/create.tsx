import { FormEvent, useMemo, useState } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import type { ReactNode } from 'react';
import CustomFieldsForm from '../../../components/crm/custom-fields-form';
import FormCard from '../../../components/crm/form-card';
import FormSection from '../../../components/crm/form-section';
import OpportunityLines from '../../../components/crm/opportunity-lines';
import PageHeader from '../../../components/common/page-header';
import Button from '../../../components/ui/button';
import FormField from '../../../components/ui/form-field';
import Input from '../../../components/ui/input';
import Textarea from '../../../components/ui/textarea';
import AppLayout from '../../../layouts/app-layout';
import { useCrmOptions } from '../../../hooks/use-crm-options';
import { fullName } from '../../../lib/format';
import type { CrmLookups, OpportunityLine } from '../../../types/crm';
import { SearchableSelect } from '@/components/common/searchable-select';

type TargetOrigin = 'customer' | 'organization' | 'lead';

export default function OpportunityCreate({
    users,
    organizationalUnits = [],
    can_assign = false,
    customers = [],
    organizations = [],
    contacts = [],
    leads = [],
    stages = [],
    products = [],
    fieldDefinitions = [],
}: CrmLookups & { can_assign?: boolean }) {
    const options = useCrmOptions();
    const defaultCurrency = options.defaultCurrency || options.currencies[0]?.value || 'ETB';

    const [origin, setOrigin] = useState<TargetOrigin>('customer');

    const { data, setData, post, processing, errors } = useForm({
        name: '',
        lead_id: '',
        customer_id: '',
        organization_id: '',
        primary_contact_id: '',
        pipeline_stage_id: stages[0] ? String(stages[0].id) : '',
        estimated_amount: '0',
        currency: defaultCurrency,
        probability: '',
        expected_close_date: '',
        assigned_to_id: '',
        organizational_unit_id: '',
        notes: '',
        line_items: [] as OpportunityLine[],
        custom_fields: {} as Record<string, string | boolean>,
    });

    // Determine current organization ID whether set directly or inferred from customer/lead
    const effectiveOrgId = useMemo(() => {
        if (origin === 'organization') {
            return data.organization_id;
        }
        if (origin === 'customer' && data.customer_id) {
            const cust = customers.find((c) => String(c.id) === String(data.customer_id));
            return cust?.organization_id ? String(cust.organization_id) : '';
        }
        if (origin === 'lead' && data.lead_id) {
            const ld = leads.find((l) => String(l.id) === String(data.lead_id));
            return ld?.organization_id ? String(ld.organization_id) : '';
        }
        return data.organization_id;
    }, [origin, data.customer_id, data.organization_id, data.lead_id, customers, leads]);

    // Filter contacts based on the effective organization
    const availableContacts = useMemo(() => {
        if (effectiveOrgId) {
            const orgContacts = contacts.filter((c) => String(c.organization_id) === String(effectiveOrgId));
            return orgContacts.length > 0 ? orgContacts : contacts;
        }
        return contacts;
    }, [effectiveOrgId, contacts]);

    function handleOriginChange(newOrigin: TargetOrigin) {
        setOrigin(newOrigin);
        setData({
            ...data,
            lead_id: '',
            customer_id: '',
            organization_id: '',
            primary_contact_id: '',
        });
    }

    function handleCustomerChange(custId: string) {
        if (!custId) {
            setData({
                ...data,
                customer_id: '',
                organization_id: '',
                primary_contact_id: '',
            });
            return;
        }

        const selectedCustomer = customers.find((c) => String(c.id) === custId);
        const orgId = selectedCustomer?.organization_id ? String(selectedCustomer.organization_id) : '';
        const indContactId = selectedCustomer?.contact_id ? String(selectedCustomer.contact_id) : '';

        // If organization customer, auto-select first contact for that organization if available
        let contactIdToSet = indContactId;
        if (orgId && !contactIdToSet) {
            const defaultContact = contacts.find((c) => String(c.organization_id) === orgId);
            if (defaultContact) {
                contactIdToSet = String(defaultContact.id);
            }
        }

        setData({
            ...data,
            customer_id: custId,
            organization_id: orgId,
            primary_contact_id: contactIdToSet,
            name: data.name || (selectedCustomer ? `${selectedCustomer.name} Opportunity` : ''),
        });
    }

    function handleOrganizationChange(orgId: string) {
        if (!orgId) {
            setData({
                ...data,
                organization_id: '',
                primary_contact_id: '',
            });
            return;
        }

        const org = organizations.find((o) => String(o.id) === orgId);
        const defaultContact = contacts.find((c) => String(c.organization_id) === orgId);

        setData({
            ...data,
            organization_id: orgId,
            primary_contact_id: defaultContact ? String(defaultContact.id) : '',
            name: data.name || (org ? `${org.name} Opportunity` : ''),
        });
    }

    function handleLeadChange(leadId: string) {
        if (!leadId) {
            setData({
                ...data,
                lead_id: '',
                organization_id: '',
                primary_contact_id: '',
            });
            return;
        }

        const selectedLead = leads.find((l) => String(l.id) === leadId);
        const orgId = selectedLead?.organization_id ? String(selectedLead.organization_id) : '';
        const contactId = selectedLead?.contact_id ? String(selectedLead.contact_id) : '';

        setData({
            ...data,
            lead_id: leadId,
            organization_id: orgId,
            primary_contact_id: contactId,
            name: data.name || (selectedLead ? `${selectedLead.name} Opportunity` : ''),
        });
    }

    function submit(event: FormEvent) {
        event.preventDefault();
        post('/crm/opportunities');
    }

    return (
        <>
            <Head title="New opportunity" />
            <PageHeader
                breadcrumbs={[
                    { label: "CRM" },
                    { label: "Opportunities", href: "/crm/opportunities" },
                    { label: "New opportunity" },
                ]}
                title="New opportunity"
                description="Fields marked * are required."
                actions={<Link href="/crm/opportunities">Back</Link>}
            />
            <FormCard onSubmit={submit} errors={errors}>
                {/* Target Type Selector */}
                <FormSection title="Opportunity">
                    <div className="rounded-xl border border-border bg-muted/30 p-4  mb-4">
                        <div className="flex flex-wrap gap-3">
                            <button
                                type="button"
                                onClick={() => handleOriginChange("customer")}
                                className={`px-3.5 py-1.5 rounded-lg text-sm font-medium border transition ${
                                    origin === "customer"
                                        ? "bg-primary text-primary-foreground border-primary shadow-xs"
                                        : "bg-white hover:bg-muted text-foreground border-border"
                                }`}
                            >
                                Existing Client (Customer)
                            </button>
                            <button
                                type="button"
                                onClick={() =>
                                    handleOriginChange("organization")
                                }
                                className={`px-3.5 py-1.5 rounded-lg text-sm font-medium border transition ${
                                    origin === "organization"
                                        ? "bg-primary text-primary-foreground border-primary shadow-xs"
                                        : "bg-white hover:bg-muted text-foreground border-border"
                                }`}
                            >
                                Prospect Organization
                            </button>
                            <button
                                type="button"
                                onClick={() => handleOriginChange("lead")}
                                className={`px-3.5 py-1.5 rounded-lg text-sm font-medium border transition ${
                                    origin === "lead"
                                        ? "bg-primary text-primary-foreground border-primary shadow-xs"
                                        : "bg-white hover:bg-muted text-foreground border-border"
                                }`}
                            >
                                Active Lead
                            </button>
                        </div>
                    </div>

                    <FormField
                        label="Opportunity Name"
                        htmlFor="name"
                        required
                        error={errors.name}
                    >
                        <Input
                            id="name"
                            placeholder="e.g. Enterprise ERP License Expansion"
                            value={data.name}
                            hasError={Boolean(errors.name)}
                            onChange={(e) => setData("name", e.target.value)}
                        />
                    </FormField>

                    <FormField
                        label="Stage"
                        htmlFor="pipeline_stage_id"
                        required
                        error={errors.pipeline_stage_id}
                    >
                        <SearchableSelect
                            id="pipeline_stage_id"
                            value={data.pipeline_stage_id}
                            options={stages.map((s) => ({
                                value: String(s.id),
                                label: s.name,
                            }))}
                            placeholder="Select stage…"
                            searchPlaceholder="Search stages…"
                            hasError={Boolean(errors.pipeline_stage_id)}
                            onChange={(value) =>
                                setData("pipeline_stage_id", value)
                            }
                        />
                    </FormField>

                    {/* Contextual Target Field based on origin */}
                    {origin === "customer" && (
                        <FormField
                            label="Client (Customer Account)"
                            htmlFor="customer_id"
                            error={errors.customer_id}
                            required
                        >
                            <SearchableSelect
                                id="customer_id"
                                value={data.customer_id}
                                options={customers.map((c) => ({
                                    value: String(c.id),
                                    label: c.name || c.number,
                                }))}
                                placeholder="Select Client…"
                                searchPlaceholder="Search clients…"
                                hasError={Boolean(errors.customer_id)}
                                clearable
                                onChange={handleCustomerChange}
                            />
                        </FormField>
                    )}

                    {origin === "organization" && (
                        <FormField
                            label="Prospect Organization"
                            htmlFor="organization_id"
                            error={errors.organization_id}
                            required
                        >
                            <SearchableSelect
                                id="organization_id"
                                value={data.organization_id}
                                options={organizations.map((org) => ({
                                    value: String(org.id),
                                    label: org.name,
                                }))}
                                placeholder="Select Organization…"
                                searchPlaceholder="Search organizations…"
                                hasError={Boolean(errors.organization_id)}
                                clearable
                                onChange={handleOrganizationChange}
                            />
                        </FormField>
                    )}

                    {origin === "lead" && (
                        <FormField
                            label="Associated Lead"
                            htmlFor="lead_id"
                            error={errors.lead_id}
                        >
                            <SearchableSelect
                                id="lead_id"
                                value={data.lead_id}
                                options={leads.map((l) => ({
                                    value: String(l.id),
                                    label: l.name,
                                }))}
                                placeholder="Select Lead…"
                                searchPlaceholder="Search leads…"
                                hasError={Boolean(errors.lead_id)}
                                clearable
                                onChange={handleLeadChange}
                            />
                        </FormField>
                    )}

                    {/* Relational Primary Contact Field: only selectable when target is an Organization or Org-Customer */}
                    {effectiveOrgId ? (
                        <FormField
                            label="Primary Contact (Filtered by Org)"
                            htmlFor="primary_contact_id"
                            error={errors.primary_contact_id}
                        >
                            <SearchableSelect
                                id="primary_contact_id"
                                value={data.primary_contact_id}
                                options={availableContacts.map((contact) => ({
                                    value: String(contact.id),
                                    label: `${fullName(contact.first_name, contact.last_name)}${
                                        contact.title
                                            ? ` — ${contact.title}`
                                            : ""
                                    }${contact.email ? ` (${contact.email})` : ""}`,
                                }))}
                                placeholder="Select Contact for this Organization…"
                                searchPlaceholder="Search contacts…"
                                hasError={Boolean(errors.primary_contact_id)}
                                clearable
                                onChange={(value) =>
                                    setData("primary_contact_id", value)
                                }
                            />
                        </FormField>
                    ) : (
                        <div className="rounded-lg border border-border/60 bg-muted/20 p-3 flex flex-col justify-center">
                            <span className="text-xs font-medium text-foreground">
                                Contact
                            </span>
                            <span className="text-xs text-muted-foreground">
                                {data.primary_contact_id
                                    ? (() => {
                                          const c = contacts.find(
                                              (ct) =>
                                                  String(ct.id) ===
                                                  String(
                                                      data.primary_contact_id,
                                                  ),
                                          );
                                          return c
                                              ? `${fullName(c.first_name, c.last_name)}${c.email ? ` (${c.email})` : ""}`
                                              : "Contact linked from individual account/lead";
                                      })()
                                    : "Automatically inherited from individual client / lead."}
                            </span>
                        </div>
                    )}
                </FormSection>

                <FormSection title="Details">
                    <FormField
                        label="Estimated amount"
                        htmlFor="estimated_amount"
                        required
                        error={errors.estimated_amount}
                    >
                        <Input
                            id="estimated_amount"
                            type="number"
                            min="0"
                            step="0.01"
                            value={data.estimated_amount}
                            onChange={(e) =>
                                setData("estimated_amount", e.target.value)
                            }
                        />
                    </FormField>

                    <FormField label="Currency" htmlFor="currency" error={errors.currency}>
                        <SearchableSelect
                            id="currency"
                            value={data.currency}
                            options={options.currencies.map((c) => ({
                                value: c.value,
                                label: c.label ? `${c.label} (${c.value})` : c.value,
                            }))}
                            placeholder="Select currency…"
                            searchPlaceholder="Search currencies…"
                            hasError={Boolean(errors.currency)}
                            onChange={(value) => setData("currency", value)}
                        />
                    </FormField>

                    {can_assign && (
                        <>
                            <FormField label="Assigned to" htmlFor="assigned_to_id" error={errors.assigned_to_id}>
                                <SearchableSelect
                                    id="assigned_to_id"
                                    value={data.assigned_to_id}
                                    options={(users || []).map((u) => ({
                                        value: String(u.id),
                                        label: u.name,
                                    }))}
                                    placeholder="Unassigned"
                                    searchPlaceholder="Search users…"
                                    hasError={Boolean(errors.assigned_to_id)}
                                    clearable
                                    onChange={(value) =>
                                        setData("assigned_to_id", value)
                                    }
                                />
                            </FormField>

                            {organizationalUnits.length > 0 && (
                                <FormField label="Responsible team (Optional)" htmlFor="organizational_unit_id" error={errors.organizational_unit_id}>
                                    <SearchableSelect
                                        id="organizational_unit_id"
                                        value={data.organizational_unit_id}
                                        options={organizationalUnits.map((unit) => ({
                                            value: String(unit.id),
                                            label: unit.name,
                                        }))}
                                        placeholder="Auto (from assignee / owner)"
                                        searchPlaceholder="Search teams…"
                                        hasError={Boolean(errors.organizational_unit_id)}
                                        clearable
                                        onChange={(value) => setData("organizational_unit_id", value)}
                                    />
                                </FormField>
                            )}
                        </>
                    )}

                    <FormField
                        label="Expected close"
                        htmlFor="expected_close_date"
                    >
                        <Input
                            id="expected_close_date"
                            type="date"
                            value={data.expected_close_date}
                            onChange={(e) =>
                                setData("expected_close_date", e.target.value)
                            }
                        />
                    </FormField>

                    <FormField
                        label="Win probability (%)"
                        htmlFor="probability"
                        error={errors.probability}
                    >
                        <Input
                            id="probability"
                            type="number"
                            min="0"
                            max="100"
                            step="1"
                            placeholder="Defaults to stage probability"
                            value={data.probability}
                            onChange={(e) =>
                                setData("probability", e.target.value)
                            }
                        />
                    </FormField>

                    <FormField label="Notes" htmlFor="notes">
                        <Textarea
                            id="notes"
                            value={data.notes}
                            onChange={(e) => setData("notes", e.target.value)}
                        />
                    </FormField>
                    <OpportunityLines
                        items={data.line_items}
                        products={products}
                        onChange={(items) => setData("line_items", items)}
                    />
                </FormSection>

                <FormSection title="Custom Fields">
                    <CustomFieldsForm
                        entityType="opportunity"
                        definitions={fieldDefinitions}
                        values={data.custom_fields}
                        errors={errors}
                        onChange={(key, value) =>
                            setData("custom_fields", {
                                ...data.custom_fields,
                                [key]: value,
                            })
                        }
                    />
                </FormSection>

                <Button type="submit" loading={processing}>
                    Create opportunity
                </Button>
            </FormCard>
        </>
    );
}

OpportunityCreate.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
