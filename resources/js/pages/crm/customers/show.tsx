import { Head, Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import FlashMessage from '../../../components/common/flash-message';
import PageHeader from '../../../components/common/page-header';
import StatusBadge from '../../../components/common/status-badge';
import ActivityList from '../../../components/crm/activity-list';
import StatusChanger from '../../../components/crm/status-changer';
import ButtonLink from '../../../components/ui/button-link';
import AppLayout from '../../../layouts/app-layout';
import type { Activity, CustomerDetail, StatusOption } from '../../../types/crm';

type Props = {
    customer: CustomerDetail;
    leads: { id: number; lead_number: string; name: string }[];
    next_statuses: StatusOption[];
    activities: Activity[];
    can: { update: boolean };
};

function Detail({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div>
            <dt className="text-sm text-slate-500">{label}</dt>
            <dd className="mt-1 text-sm text-slate-900">{children || '—'}</dd>
        </div>
    );
}

export default function CustomersShow({ customer, leads, next_statuses, activities, can }: Props) {
    return (
        <>
            <Head title={customer.customer_number} />
            <PageHeader
                title={customer.customer_number}
                description={customer.organization}
                actions={
                    <>
                        <ButtonLink href="/customers" variant="secondary">
                            Back to customers
                        </ButtonLink>
                        {can.update && <ButtonLink href={`/customers/${customer.id}/edit`}>Edit customer</ButtonLink>}
                    </>
                }
            />
            <FlashMessage />

            <div className="max-w-3xl space-y-6">
                <section className="rounded-xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
                    <dl className="grid gap-4 md:grid-cols-2">
                        <Detail label="Status">
                            <StatusBadge status={customer.status} label={customer.status_label} />
                        </Detail>
                        <Detail label="Owner">{customer.owner}</Detail>
                        <Detail label="Primary contact">{customer.primary_contact?.name}</Detail>
                        <Detail label="Contact email">{customer.primary_contact?.email}</Detail>
                        <Detail label="Contact phone">{customer.primary_contact?.phone}</Detail>
                        <Detail label="Created">{customer.created_at}</Detail>
                    </dl>
                    {customer.notes && <p className="mt-4 whitespace-pre-line text-sm text-slate-700">{customer.notes}</p>}
                </section>

                <section className="rounded-xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
                    <h2 className="mb-3 text-base font-semibold text-slate-900">Converted from leads</h2>
                    {leads.length === 0 ? (
                        <p className="text-sm text-slate-500">This customer was not created from a lead.</p>
                    ) : (
                        <ul className="divide-y divide-slate-100">
                            {leads.map((lead) => (
                                <li key={lead.id} className="py-2 text-sm">
                                    <Link href={`/leads/${lead.id}`} className="font-medium text-indigo-600 hover:text-indigo-800">
                                        {lead.lead_number}
                                    </Link>
                                    <span className="ml-2 text-slate-600">{lead.name}</span>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                {can.update && (
                    <section className="rounded-xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
                        <h2 className="mb-3 text-base font-semibold text-slate-900">Status</h2>
                        <StatusChanger url={`/customers/${customer.id}/status`} options={next_statuses} />
                    </section>
                )}

                <ActivityList activities={activities} />
            </div>
        </>
    );
}

CustomersShow.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
