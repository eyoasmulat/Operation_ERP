import { FormEvent } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import type { ReactNode } from 'react';
import FlashMessage from '../../../components/common/flash-message';
import PageHeader from '../../../components/common/page-header';
import StatusBadge from '../../../components/common/status-badge';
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
            <dt className="text-sm text-muted-foreground">{label}</dt>
            <dd className="mt-1 text-sm text-foreground">{children || '—'}</dd>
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
                        <ButtonLink href={`/crm/activities/create?type=meeting&related_type=opportunity&related_id=${opportunity.id}`} variant="outline">
                            Schedule Meeting
                        </ButtonLink>
                        <ButtonLink href="/crm/opportunities" variant="secondary">
                            Back
                        </ButtonLink>
                        <ButtonLink href={`/crm/opportunities/${opportunity.id}/edit`}>Edit</ButtonLink>
                    </>
                }
            />
            <FlashMessage />
            <div className="space-y-6">
                <section className="rounded-2xl border border-border bg-card p-6">
                    <dl className="grid gap-4 md:grid-cols-2">
                        <Detail label="Status">
                            <StatusBadge status={opportunity.opportunity_status ?? 'open'} />
                        </Detail>
                        <Detail label="Stage">{opportunity.stage?.name}</Detail>
                        <Detail label="Win probability">
                            {opportunity.probability !== null && opportunity.probability !== undefined
                                ? `${opportunity.probability}%`
                                : '—'}
                        </Detail>
                        <Detail label="Amount">
                            {opportunity.currency ?? 'ETB'} {Number(opportunity.estimated_amount ?? 0).toLocaleString()}
                        </Detail>
                        <Detail label="Customer">
                            {opportunity.customer ? (
                                <Link href={`/crm/customers/${opportunity.customer.id}`} className="text-primary hover:underline">
                                    {opportunity.customer.number}
                                </Link>
                            ) : (
                                '—'
                            )}
                        </Detail>
                        <Detail label="Organization">{opportunity.organization?.name}</Detail>
                        <Detail label="Owner">{opportunity.owner?.name}</Detail>
                        <Detail label="Expected close">{opportunity.expected_close_date}</Detail>
                        {opportunity.actual_close_date && (
                            <Detail label="Actual close date">{opportunity.actual_close_date}</Detail>
                        )}
                    </dl>
                    {opportunity.notes && <p className="mt-4 whitespace-pre-line text-sm text-foreground">{opportunity.notes}</p>}
                </section>

                {opportunity.line_items && opportunity.line_items.length > 0 && (
                    <section className="rounded-2xl border border-border bg-card p-6">
                        <h2 className="mb-4 text-base font-semibold text-foreground">Quoted products</h2>
                        <div className="overflow-x-auto">
                            <table className="w-full text-left text-sm">
                                <thead className="border-b border-border text-xs uppercase text-muted-foreground">
                                    <tr>
                                        <th className="py-2.5 pr-4">Description</th>
                                        <th className="py-2.5 px-4 text-right">Quantity</th>
                                        <th className="py-2.5 px-4 text-right">Unit Price</th>
                                        <th className="py-2.5 px-4 text-right">Discount</th>
                                        <th className="py-2.5 pl-4 text-right">Total</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-border">
                                    {opportunity.line_items.map((line, idx) => {
                                        const qty = Number(line.quantity || 0);
                                        const price = Number(line.unit_price || 0);
                                        const discount = Number(line.discount_amount || 0);
                                        const total = line.line_total !== undefined && line.line_total !== null
                                            ? Number(line.line_total)
                                            : Math.max(0, qty * price - discount);

                                        return (
                                            <tr key={line.id ?? idx}>
                                                <td className="py-2.5 pr-4 text-foreground">
                                                    <span className="font-medium">{line.description || 'Quotation item'}</span>
                                                </td>
                                                <td className="py-2.5 px-4 text-right text-muted-foreground">{qty}</td>
                                                <td className="py-2.5 px-4 text-right text-muted-foreground">
                                                    {(line.currency_code ?? opportunity.currency ?? 'ETB')} {price.toFixed(2)}
                                                </td>
                                                <td className="py-2.5 px-4 text-right text-muted-foreground">
                                                    {discount > 0 ? `${discount.toFixed(2)}` : '—'}
                                                </td>
                                                <td className="py-2.5 pl-4 text-right font-medium text-foreground">
                                                    {(line.currency_code ?? opportunity.currency ?? 'ETB')} {total.toFixed(2)}
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>
                    </section>
                )}

                {allowedStages.length > 0 && (
                    <section className="rounded-2xl border border-border bg-card p-6">
                        <h2 className="mb-3 text-base font-semibold text-foreground">Move stage</h2>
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
