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
import { fullName } from '../../../lib/format';
import type { ActivityRow, ContactRow, CrmLookups } from '../../../types/crm';
import AuditHistory from '../../../components/audit/audit-history';

type Props = CrmLookups & { contact: ContactRow; activities: ActivityRow[]; customFields?: Record<string, string | number | boolean | null> };

export default function ContactShow({ contact, activities, customFields = {} }: Props) {
    const name = fullName(contact.first_name, contact.last_name);

    return (
        <>
            <Head title={name} />
            <PageHeader
                title={name}
                description={contact.number}
                actions={
                    <div className="flex gap-2">
                        <ButtonLink href={`/crm/activities/create?type=meeting&related_type=contact&related_id=${contact.id}`} variant="outline">
                            Schedule Meeting
                        </ButtonLink>
                        <Link href={`/crm/leads/create?entry_mode=existing_contact&contact_id=${contact.id}`}>
                            <Button type="button" variant="primary">
                                Add Lead
                            </Button>
                        </Link>
                        <Link href={`/crm/contacts/${contact.id}/edit`}>
                            <Button type="button" variant="secondary">
                                Edit
                            </Button>
                        </Link>
                        <ArchiveButton href={`/crm/contacts/${contact.id}`} />
                    </div>
                }
            />
            <SectionCard title="Details">
                <DefinitionList
                    items={[
                        { label: 'Email', value: contact.email },
                        { label: 'Phone', value: contact.phone },
                        { label: 'Mobile phone', value: contact.mobile_phone },
                        { label: 'Department', value: contact.department },
                        { label: 'Title', value: contact.title },
                        { label: 'Preferred contact', value: contact.preferred_contact_method },
                        {
                            label: 'Organization',
                            value: contact.organization ? (
                                <Link className="text-primary hover:underline" href={`/crm/organizations/${contact.organization_id}`}>
                                    {contact.organization.name}
                                </Link>
                            ) : (
                                '—'
                            ),
                        },
                        { label: 'Owner', value: contact.owner?.name },
                        {
                            label: 'Customer',
                            value: contact.customer ? (
                                <Link className="text-primary hover:underline" href={`/crm/customers/${contact.customer.id}`}>
                                    {contact.customer.number}
                                </Link>
                            ) : (
                                '—'
                            ),
                        },
                    ]}
                />
            </SectionCard>
            {Object.keys(customFields).length > 0 && (
                <section className="mt-6">
                    <SectionCard title="Custom fields">
                        <DefinitionList items={Object.entries(customFields).map(([label, value]) => ({ label, value: String(value ?? '—') }))} />
                    </SectionCard>
                </section>
            )}
            <RelatedActivities activities={activities} relatedType="contact" relatedId={contact.id} />
            <AuditHistory type="contact" id={contact.id} />
        </>
    );
}

ContactShow.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
