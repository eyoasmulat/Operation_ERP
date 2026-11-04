import { FormEvent } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import type { ReactNode } from 'react';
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
import Input from '../../../components/ui/input';
import Select from '../../../components/ui/select';
import AppLayout from '../../../layouts/app-layout';
import type { ActivityRow, LeadDetail, OrganizationRow, StatusOption } from '../../../types/crm';
import AuditHistory from '@/components/audit/audit-history';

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
    const convertForm = useForm({
        party_type: 'organization',
        organization_id: '',
        organization_name: lead.company_name ?? '',
        create_customer: true as boolean,
        create_opportunity: false as boolean,
    });

    function submitConvert(event: FormEvent) {
        event.preventDefault();
        convertForm.post(`/crm/leads/${lead.id}/convert`);
    }

    const fullName = `${lead.first_name} ${lead.last_name}`.trim();

    return (
        <>
            <Head title={`${lead.number} - Lead`} />
            <PageHeader
                breadcrumbs={[{ label: 'CRM' }, { label: 'Leads', href: '/crm/leads' }, { label: fullName }]}
                title={fullName}
                description={`${lead.number} · Lead details`}
                actions={
                    <>
                        <ButtonLink href="/crm/leads" variant="secondary">
                            Back
                        </ButtonLink>
                        {can.update && <ButtonLink href={`/crm/leads/${lead.id}/edit`}>Edit</ButtonLink>}
                    </>
                }
            />
            <FlashMessage />

            <div className="grid gap-6 lg:grid-cols-[minmax(0,1fr)_22rem]">
                <div className="space-y-6">
                    <section className="rounded-2xl border border-border bg-card p-6">
                        <EntityHeader
                            name={fullName}
                            subline={lead.email}
                            badge={<StatusBadge status={status} label={lead.status_label ?? status.replaceAll('_', ' ')} />}
                        />
                        <DefinitionList
                            items={[
                                { label: 'Status', value: lead.status_label ?? status.replaceAll('_', ' ') },
                                { label: 'Owner', value: lead.owner?.name },
                                { label: 'Company', value: lead.company_name },
                                { label: 'Source', value: lead.source?.name },
                                { label: 'Email', value: lead.email },
                                { label: 'Phone', value: lead.phone },
                                { label: 'Created', value: lead.created_at },
                                {
                                    label: 'First response',
                                    value: lead.first_response_at
                                        ? `${lead.first_response_at}${lead.first_response_channel ? ` · ${lead.first_response_channel.replaceAll('_', ' ')}` : ''}`
                                        : null,
                                },
                                { label: 'Responded by', value: lead.first_response_by?.name },
                                {
                                    label: 'Last contact',
                                    value: lead.last_contacted_at
                                        ? `${lead.last_contacted_at}${lead.last_contacted_channel ? ` · ${lead.last_contacted_channel.replaceAll('_', ' ')}` : ''}`
                                        : null,
                                },
                                {
                                    label: 'Customer',
                                    value: customer ? (
                                        <Link href={`/crm/customers/${customer.id}`} className="text-primary hover:text-brand-teal-hover">
                                            {customer.number ?? customer.customer_number}
                                        </Link>
                                    ) : null,
                                },
                            ]}
                        />
                    </section>

                    {lead.notes && (
                        <SectionCard title="Notes">
                            <p className="text-sm whitespace-pre-line text-foreground">{lead.notes}</p>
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
                        <p className="mb-4 rounded-[10px] bg-background px-3.5 py-2.5 text-sm text-muted-foreground">
                            Creates a customer from this lead.
                        </p>
                        <form onSubmit={submitConvert} className="space-y-4">
                            <div className="space-y-4">
                                <FormField label="Party type" htmlFor="party_type" error={convertForm.errors.party_type} required>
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
                                        <FormField label="Existing organization" htmlFor="organization_id" error={convertForm.errors.organization_id}>
                                            <Select
                                                id="organization_id"
                                                value={convertForm.data.organization_id}
                                                onChange={(e) => convertForm.setData('organization_id', e.target.value)}
                                            >
                                                <option value="">Create new…</option>
                                                {organizations.map((organization) => (
                                                    <option key={organization.id} value={organization.id}>
                                                        {organization.name}
                                                    </option>
                                                ))}
                                            </Select>
                                        </FormField>
                                        {!convertForm.data.organization_id && (
                                            <FormField
                                                label="Organization name"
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
                                        )}
                                    </>
                                )}
                            </div>
                            <Button type="submit" loading={convertForm.processing}>
                                Convert to customer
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
