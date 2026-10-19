import { Head, Link, router } from '@inertiajs/react';
import type { ReactNode } from 'react';
import FlashMessage from '../../../components/common/flash-message';
import PageHeader from '../../../components/common/page-header';
import StatusBadge from '../../../components/common/status-badge';
import ActivityList from '../../../components/crm/activity-list';
import StatusChanger from '../../../components/crm/status-changer';
import Button from '../../../components/ui/button';
import ButtonLink from '../../../components/ui/button-link';
import AppLayout from '../../../layouts/app-layout';
import type { Activity, LeadDetail, StatusOption } from '../../../types/crm';

type Props = {
    lead: LeadDetail;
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

export default function LeadsShow({ lead, next_statuses, activities, can }: Props) {
    function convert() {
        if (window.confirm('Convert this lead into a customer?')) {
            router.post(`/leads/${lead.id}/convert`);
        }
    }

    return (
        <>
            <Head title={lead.lead_number} />
            <PageHeader
                title={lead.lead_number}
                description={lead.name}
                actions={
                    <>
                        <ButtonLink href="/leads" variant="secondary">
                            Back to leads
                        </ButtonLink>
                        {can.update && <ButtonLink href={`/leads/${lead.id}/edit`}>Edit lead</ButtonLink>}
                    </>
                }
            />
            <FlashMessage />

            <div className="max-w-3xl space-y-6">
                <section className="rounded-xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
                    <dl className="grid gap-4 md:grid-cols-2">
                        <Detail label="Status">
                            <StatusBadge status={lead.status} label={lead.status_label} />
                        </Detail>
                        <Detail label="Owner">{lead.owner}</Detail>
                        <Detail label="Company">{lead.company_name}</Detail>
                        <Detail label="Source">{lead.source}</Detail>
                        <Detail label="Email">{lead.email}</Detail>
                        <Detail label="Phone">{lead.phone}</Detail>
                        <Detail label="Created">{lead.created_at}</Detail>
                        <Detail label="Customer">
                            {lead.customer && (
                                <Link href={`/customers/${lead.customer.id}`} className="text-indigo-600 hover:text-indigo-800">
                                    {lead.customer.customer_number}
                                </Link>
                            )}
                        </Detail>
                    </dl>
                    {lead.notes && <p className="mt-4 whitespace-pre-line text-sm text-slate-700">{lead.notes}</p>}
                </section>

                {can.update && (
                    <section className="rounded-xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
                        <h2 className="mb-3 text-base font-semibold text-slate-900">Status</h2>
                        <StatusChanger url={`/leads/${lead.id}/status`} options={next_statuses} />
                        {lead.status === 'qualified' && (
                            <div className="mt-4 border-t border-slate-100 pt-4">
                                <Button onClick={convert}>Convert to customer</Button>
                            </div>
                        )}
                    </section>
                )}

                <ActivityList activities={activities} />
            </div>
        </>
    );
}

LeadsShow.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
