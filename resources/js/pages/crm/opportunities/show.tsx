import { FormEvent } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import type { ReactNode } from 'react';
import FlashMessage from '../../../components/common/flash-message';
import PageHeader from '../../../components/common/page-header';
import RelatedActivities from '../../../components/crm/related-activities';
import Button from '../../../components/ui/button';
import ButtonLink from '../../../components/ui/button-link';
import FormField from '../../../components/ui/form-field';
import Select from '../../../components/ui/select';
import Textarea from '../../../components/ui/textarea';
import AppLayout from '../../../layouts/app-layout';
import type { ActivityRow, OpportunityRow } from '../../../types/crm';
import AuditHistory from '@/components/audit/audit-history';

type Stage = { id: number; name: string };

type Props = {
    opportunity: OpportunityRow & {
        stage_histories?: Array<{ id: number; note?: string | null; to_stage?: Stage | null; created_at?: string }>;
    };
    allowedStages?: Stage[];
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

export default function OpportunityShow({ opportunity, allowedStages = [], activities = [] }: Props) {
    const form = useForm({
        pipeline_stage_id: '',
        note: '',
        lost_reason: '',
    });

    function transition(event: FormEvent) {
        event.preventDefault();
        form.post(`/crm/opportunities/${opportunity.id}/transition`);
    }

    return (
        <>
            <Head title={opportunity.number} />
            <PageHeader
                title={opportunity.name}
                description={opportunity.number}
                actions={
                    <>
                        <ButtonLink href="/crm/opportunities" variant="secondary">
                            Back
                        </ButtonLink>
                        <ButtonLink href={`/crm/opportunities/${opportunity.id}/edit`}>Edit</ButtonLink>
                    </>
                }
            />
            <FlashMessage />
            <div className="space-y-6">
                <section className="rounded-xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
                    <dl className="grid gap-4 md:grid-cols-2">
                        <Detail label="Stage">{opportunity.stage?.name}</Detail>
                        <Detail label="Amount">
                            {opportunity.currency ?? 'USD'} {Number(opportunity.estimated_amount ?? 0).toLocaleString()}
                        </Detail>
                        <Detail label="Customer">
                            {opportunity.customer ? (
                                <Link href={`/crm/customers/${opportunity.customer.id}`} className="text-indigo-700 hover:underline">
                                    {opportunity.customer.number}
                                </Link>
                            ) : (
                                '—'
                            )}
                        </Detail>
                        <Detail label="Organization">{opportunity.organization?.name}</Detail>
                        <Detail label="Owner">{opportunity.owner?.name}</Detail>
                        <Detail label="Expected close">{opportunity.expected_close_date}</Detail>
                    </dl>
                    {opportunity.notes && <p className="mt-4 whitespace-pre-line text-sm text-slate-700">{opportunity.notes}</p>}
                </section>

                {allowedStages.length > 0 && (
                    <section className="rounded-xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
                        <h2 className="mb-3 text-base font-semibold text-slate-900">Move stage</h2>
                        <form onSubmit={transition} className="space-y-3">
                            <FormField label="Next stage" htmlFor="pipeline_stage_id" required error={form.errors.pipeline_stage_id}>
                                <Select
                                    id="pipeline_stage_id"
                                    value={form.data.pipeline_stage_id}
                                    onChange={(e) => form.setData('pipeline_stage_id', e.target.value)}
                                >
                                    <option value="">Select stage…</option>
                                    {allowedStages.map((stage) => (
                                        <option key={stage.id} value={stage.id}>
                                            {stage.name}
                                        </option>
                                    ))}
                                </Select>
                            </FormField>
                            <FormField label="Note" htmlFor="note" error={form.errors.note}>
                                <Textarea id="note" value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} />
                            </FormField>
                            <Button type="submit" loading={form.processing}>
                                Update stage
                            </Button>
                        </form>
                    </section>
                )}

                <RelatedActivities activities={activities} relatedType="opportunity" relatedId={opportunity.id} />
            </div>
            <AuditHistory type="opportunity" id={opportunity.id} />
        </>
    );
}

OpportunityShow.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
