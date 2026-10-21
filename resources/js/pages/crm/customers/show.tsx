import { Head, Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import FlashMessage from '../../../components/common/flash-message';
import PageHeader from '../../../components/common/page-header';
import StatusBadge from '../../../components/common/status-badge';
import RelatedActivities from '../../../components/crm/related-activities';
import ButtonLink from '../../../components/ui/button-link';
import AppLayout from '../../../layouts/app-layout';
import { fullName } from '../../../lib/format';
import type { ActivityRow, CustomerRow } from '../../../types/crm';

type Props = {
    customer: CustomerRow;
    displayName?: string;
    activities?: ActivityRow[];
};

function Detail({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div>
            <dt className="text-sm text-slate-500">{label}</dt>
            <dd className="mt-1 text-sm text-slate-900">{children || '—'}</dd>
        </div>
    );
}

export default function CustomersShow({ customer, displayName, activities = [] }: Props) {
    const title = displayName ?? customer.number;
    const status = typeof customer.status === 'string' ? customer.status : 'active';
    const ownerName = typeof customer.owner === 'string' ? customer.owner : customer.owner?.name;

    return (
        <>
            <Head title={title} />
            <PageHeader
                title={title}
                description={customer.number}
                actions={
                    <>
                        <ButtonLink href="/crm/customers" variant="secondary">
                            Back to customers
                        </ButtonLink>
                        <ButtonLink href={`/crm/customers/${customer.id}/edit`}>Edit customer</ButtonLink>
                    </>
                }
            />
            <FlashMessage />

            <div className="max-w-3xl space-y-6">
                <section className="rounded-xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
                    <dl className="grid gap-4 md:grid-cols-2">
                        <Detail label="Status">
                            <StatusBadge status={status} label={status} />
                        </Detail>
                        <Detail label="Owner">{ownerName}</Detail>
                        <Detail label="Party type">{customer.party_type}</Detail>
                        <Detail label="Organization">
                            {customer.organization ? (
                                <Link
                                    href={`/crm/organizations/${customer.organization.id}`}
                                    className="text-indigo-600 hover:text-indigo-800"
                                >
                                    {customer.organization.name}
                                </Link>
                            ) : (
                                '—'
                            )}
                        </Detail>
                        <Detail label="Contact">
                            {customer.contact
                                ? fullName(customer.contact.first_name, customer.contact.last_name)
                                : '—'}
                        </Detail>
                        <Detail label="Contact email">{customer.contact?.email}</Detail>
                        <Detail label="Contact phone">{customer.contact?.phone}</Detail>
                    </dl>
                    {customer.notes && <p className="mt-4 whitespace-pre-line text-sm text-slate-700">{customer.notes}</p>}
                </section>

                <RelatedActivities activities={activities} relatedType="customer" relatedId={customer.id} />
            </div>
        </>
    );
}

CustomersShow.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
