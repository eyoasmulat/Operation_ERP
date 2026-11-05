import { Head, Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import ArchiveButton from '../../../components/crm/archive-button';
import DefinitionList from '../../../components/crm/definition-list';
import RelatedActivities from '../../../components/crm/related-activities';
import SectionCard from '../../../components/crm/section-card';
import PageHeader from '../../../components/common/page-header';
import Button from '../../../components/ui/button';
import ButtonLink from '../../../components/ui/button-link';
import AppLayout from '../../../layouts/app-layout';
import type { ActivityRow, ContactRow, CrmLookups, OrganizationRow } from '../../../types/crm';
import AuditHistory from '@/components/audit/audit-history';

type Props = CrmLookups & {
    organization: OrganizationRow & { contacts?: ContactRow[] };
    activities: ActivityRow[];
    customFields?: Record<string, string | number | boolean | null>;
};

export default function OrganizationShow({ organization, activities, customFields = {} }: Props) {
    return (
        <>
            <Head title={organization.name} />
            <PageHeader
                title={organization.name}
                description={organization.number}
                actions={
                    <div className="flex gap-2">
                        <ButtonLink href={`/crm/activities/create?type=meeting&related_type=organization&related_id=${organization.id}`} variant="outline">
                            Schedule Meeting
                        </ButtonLink>
                        <Link href={`/crm/leads/create?entry_mode=existing_organization&organization_id=${organization.id}`}>
                            <Button type="button" variant="primary">
                                Add Lead
                            </Button>
                        </Link>
                        <Link href={`/crm/organizations/${organization.id}/edit`}>
                            <Button type="button" variant="secondary">
                                Edit
                            </Button>
                        </Link>
                        <ArchiveButton href={`/crm/organizations/${organization.id}`} />
                    </div>
                }
            />
            <SectionCard title="Details">
                <DefinitionList
                    items={[
                        { label: 'Status', value: organization.is_active === false ? 'Inactive' : 'Active' },
                        { label: 'Legal name', value: organization.legal_name },
                        { label: 'Tax identifier', value: organization.tax_identifier },
                        { label: 'Email', value: organization.email },
                        { label: 'Phone', value: organization.phone },
                        { label: 'Website', value: organization.website },
                        { label: 'Industry', value: organization.industry },
                        { label: 'City', value: organization.city },
                        { label: 'Country', value: organization.country ? (organization.country_code ? `${organization.country} (${organization.country_code})` : organization.country) : organization.country_code },
                        { label: 'Address', value: [organization.address_line_1, organization.address_line_2, organization.region, organization.postal_code].filter(Boolean).join(', ') || organization.address },
                        { label: 'Owner', value: organization.owner?.name },
                        {
                            label: 'Customer',
                            value: organization.customer ? (
                                <Link className="text-primary hover:underline" href={`/crm/customers/${organization.customer.id}`}>
                                    {organization.customer.number}
                                </Link>
                            ) : (
                                '—'
                            ),
                        },
                    ]}
                />
                {organization.notes && <p className="mt-4 text-sm text-foreground">{organization.notes}</p>}
            </SectionCard>
            <section className="mt-6">
                <SectionCard
                    title="Contacts"
                    actions={
                        <Link className="text-sm font-medium text-primary hover:underline" href={`/crm/contacts/create?organization_id=${organization.id}`}>
                            Add contact
                        </Link>
                    }
                >
                    <ul className="space-y-1 text-sm">
                        {(organization.contacts ?? []).length === 0 && <li className="text-muted-foreground">No contacts yet.</li>}
                        {(organization.contacts ?? []).map((contact) => (
                            <li key={contact.id}>
                                <Link className="text-primary hover:underline" href={`/crm/contacts/${contact.id}`}>
                                    {contact.first_name} {contact.last_name}
                                </Link>
                            </li>
                        ))}
                    </ul>
                </SectionCard>
            </section>
            {Object.keys(customFields).length > 0 && (
                <section className="mt-6">
                    <SectionCard title="Custom fields">
                        <DefinitionList items={Object.entries(customFields).map(([label, value]) => ({ label, value: String(value ?? '—') }))} />
                    </SectionCard>
                </section>
            )}
            <RelatedActivities activities={activities} relatedType="organization" relatedId={organization.id} />
            <AuditHistory type="organization" id={organization.id} />
        </>
    );
}

OrganizationShow.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
