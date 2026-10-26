import { FormEvent } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import type { ReactNode } from 'react';
import FlashMessage from '../../../components/common/flash-message';
import PageHeader from '../../../components/common/page-header';
import StatusBadge from '../../../components/common/status-badge';
import RelatedActivities from '../../../components/crm/related-activities';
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

function Detail({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div>
            <dt className="text-sm text-slate-500">{label}</dt>
            <dd className="mt-1 text-sm text-slate-900">{children || '—'}</dd>
        </div>
    );
}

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

    return (
        <>
            <Head title={`${lead.number} - Lead`} />
            <PageHeader
                title={lead.number}
                description={`${lead.first_name} ${lead.last_name}`}
                actions={
                    <>
                        <ButtonLink href="/crm/leads" variant="secondary">
                            Back to leads
                        </ButtonLink>
                        {can.update && <ButtonLink href={`/crm/leads/${lead.id}/edit`}>Edit lead</ButtonLink>}
                    </>
                }
            />
            <FlashMessage />

            <div className="space-y-6">
                <section className="rounded-xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
                    <dl className="grid gap-4 md:grid-cols-2">
                        <Detail label="Status">
                            <StatusBadge status={status} label={lead.status_label ?? status.replaceAll('_', ' ')} />
                        </Detail>
                        <Detail label="Owner">{lead.owner?.name ?? '—'}</Detail>
                        <Detail label="Company">{lead.company_name}</Detail>
                        <Detail label="Source">{lead.source?.name ?? '—'}</Detail>
                        <Detail label="Email">{lead.email}</Detail>
                        <Detail label="Phone">{lead.phone}</Detail>
                        <Detail label="Created">{lead.created_at}</Detail>
                        <Detail label="Customer">
                            {customer ? (
                                <Link href={`/crm/customers/${customer.id}`} className="text-indigo-600 hover:text-indigo-800">
                                    {customer.number ?? customer.customer_number}
                                </Link>
                            ) : (
                                '—'
                            )}
                        </Detail>
                    </dl>
                    {lead.notes && <p className="mt-4 whitespace-pre-line text-sm text-slate-700">{lead.notes}</p>}
                </section>

                {can.update && status !== 'converted' && (
                    <section className="rounded-xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
                        <h2 className="mb-3 text-base font-semibold text-slate-900">Status</h2>
                        <StatusChanger url={`/crm/leads/${lead.id}/status`} options={next_statuses} />
                    </section>
                )}

                {can.convert && status !== 'converted' && (
                    <section className="rounded-xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
                        <h2 className="mb-3 text-base font-semibold text-slate-900">Convert lead</h2>
                        <form onSubmit={submitConvert} className="space-y-4">
                            <div className="grid gap-4 md:grid-cols-2">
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
                    </section>
                )}

                {/* <RelatedActivities activities={activities} relatedType="lead" relatedId={lead.id} /> */}
            </div>
            <AuditHistory type="lead" id={lead.id} />
        </>
    );
}

LeadsShow.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
