import { FormEvent, ReactNode, useState } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Clock, FileText, History, Package, Pencil, Plus } from 'lucide-react';
import AuditHistory from '../../../components/audit/audit-history';
import DetailHeader, { type DetailTab } from '../../../components/common/detail-header';
import FlashMessage from '../../../components/common/flash-message';
import StatusBadge from '../../../components/common/status-badge';
import DefinitionList from '../../../components/crm/definition-list';
import OpportunityQuoteDrawer from '../../../components/crm/opportunity-quote-drawer';
import RelatedActivities from '../../../components/crm/related-activities';
import SectionCard from '../../../components/crm/section-card';
import Button from '../../../components/ui/button';
import ButtonLink from '../../../components/ui/button-link';
import FormField from '../../../components/ui/form-field';
import Select from '../../../components/ui/select';
import Textarea from '../../../components/ui/textarea';
import { useTab } from '../../../hooks/use-tab';
import AppLayout from '../../../layouts/app-layout';
import type { ActivityRow, OpportunityRow } from '../../../types/crm';

type Stage = { id: number; name: string };

type Props = {
    opportunity: OpportunityRow & {
        stage_histories?: Array<{ id: number; note?: string | null; to_stage?: Stage | null; created_at?: string }>;
    };
    allowedStages?: Stage[];
    activities?: ActivityRow[];
    products?: Array<{ id: number; name: string; sku?: string; unit_price?: number; currency?: string }>;
    customFields?: Record<string, string | number | boolean | null>;
    financeInvoices?: {
        can_create: boolean;
        count: number;
        total_invoiced: number;
        items: Array<{ id: number; invoice_number: string; status: string; total: number; balance_due: number; currency: string }>;
    };
};

export default function OpportunityShow({
    opportunity,
    allowedStages = [],
    activities = [],
    products = [],
    customFields = {},
    financeInvoices,
}: Props) {
    const [quoteDrawerOpen, setQuoteDrawerOpen] = useState(false);
    const [activeTab, setActiveTab] = useTab('overview');

    const form = useForm({
        pipeline_stage_id: '',
        note: '',
        lost_reason: '',
    });

    function transition(event: FormEvent) {
        event.preventDefault();
        form.post(`/crm/opportunities/${opportunity.id}/transition`);
    }

    const lineItems = opportunity.line_items ?? [];
    const lineItemsTotal = lineItems.reduce((acc, line) => {
        const qty = Number(line.quantity || 0);
        const price = Number(line.unit_price || 0);
        const discount = Number(line.discount_amount || 0);
        const total = line.line_total !== undefined && line.line_total !== null
            ? Number(line.line_total)
            : Math.max(0, qty * price - discount);
        return acc + total;
    }, 0);

    const tabs: DetailTab[] = [
        { key: 'overview', label: 'Overview' },
        { key: 'quotes', label: 'Quoted Products', count: lineItems.length },
        { key: 'activities', label: 'Activities', count: activities.length },
        { key: 'history', label: 'History & Stage Logs', count: opportunity.stage_histories?.length ?? 0 },
    ];

    const currency = opportunity.currency ?? 'ETB';
    const estimatedAmount = Number(opportunity.estimated_amount ?? 0);

    return (
        <>
            <Head title={opportunity.name} />

            <DetailHeader
                breadcrumbs={[
                    { label: 'CRM', href: '/crm/opportunities' },
                    { label: 'Opportunities', href: '/crm/opportunities' },
                    { label: opportunity.name },
                ]}
                avatar={opportunity.name}
                title={opportunity.name}
                badges={
                    <>
                        <StatusBadge status={opportunity.opportunity_status ?? 'open'} />
                        <span className="inline-flex items-center gap-1.5 rounded-full border border-primary/20 bg-primary/5 px-2.5 py-0.5 text-xs font-semibold text-primary">
                            <span className="size-1.5 rounded-full bg-primary" aria-hidden />
                            {opportunity.stage?.name ?? 'No Stage'}
                        </span>
                        <span className="inline-flex items-center rounded-full border border-emerald-500/20 bg-emerald-500/10 px-2.5 py-0.5 font-mono text-xs font-bold text-emerald-700">
                            {currency} {estimatedAmount.toLocaleString()}
                        </span>
                        {opportunity.probability !== null && opportunity.probability !== undefined && (
                            <span className="inline-flex items-center rounded-full border border-blue-500/20 bg-blue-500/10 px-2.5 py-0.5 text-xs font-semibold text-blue-700">
                                {opportunity.probability}% Win prob
                            </span>
                        )}
                    </>
                }
                meta={
                    <div className="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-[#5B6B86]">
                        <span className="font-mono font-semibold text-[#0A1F44]">{opportunity.number}</span>
                        <span>•</span>
                        <span>
                            Owner: <strong className="font-semibold text-[#0A1F44]">{opportunity.owner?.name ?? 'Unassigned'}</strong>
                        </span>
                        {opportunity.organizational_unit?.name && (
                            <>
                                <span>•</span>
                                <span>
                                    Team: <strong className="font-semibold text-[#0A1F44]">{opportunity.organizational_unit.name}</strong>
                                </span>
                            </>
                        )}
                        <span>•</span>
                        <span>Expected close: <strong className="font-semibold text-[#0A1F44]">{opportunity.expected_close_date ?? '—'}</strong></span>
                    </div>
                }
                actions={
                    <div className="flex flex-wrap items-center gap-2">
                        <Button
                            type="button"
                            variant="primary"
                            onClick={() => setQuoteDrawerOpen(true)}
                            className="gap-2"
                        >
                            <Package className="size-4" />
                            <span>Manage Products</span>
                            {lineItems.length > 0 && (
                                <span className="rounded-full bg-white/20 px-1.5 py-0.2 text-[10px] font-bold text-white">
                                    {lineItems.length}
                                </span>
                            )}
                        </Button>
                        {financeInvoices?.can_create && opportunity.customer && (
                            <ButtonLink
                                href={`/finance/invoices/create?opportunity_id=${opportunity.id}`}
                                variant="secondary"
                            >
                                <FileText className="size-3.5 mr-1" />
                                Create Invoice
                                {financeInvoices.count > 0 && (
                                    <span className="ml-1.5 rounded-full bg-primary/15 px-1.5 py-0.5 text-[10px] font-bold text-primary">
                                        {financeInvoices.count}
                                    </span>
                                )}
                            </ButtonLink>
                        )}
                        <ButtonLink
                            href={`/crm/activities/create?type=meeting&related_type=opportunity&related_id=${opportunity.id}`}
                            variant="outline"
                        >
                            Schedule Meeting
                        </ButtonLink>
                        <ButtonLink href={`/crm/opportunities/${opportunity.id}/edit`} variant="secondary">
                            <Pencil className="size-3.5 mr-1" />
                            Edit
                        </ButtonLink>
                        <ButtonLink href="/crm/opportunities" variant="outline">
                            <ArrowLeft className="size-3.5 mr-1" />
                            Back
                        </ButtonLink>
                    </div>
                }
                tabs={tabs}
                activeTab={activeTab}
                onTabChange={setActiveTab}
            />

            <FlashMessage />

            <div className="mt-6 space-y-6">
                {activeTab === 'overview' && (
                    <div className="grid gap-6 lg:grid-cols-3">
                        <div className="space-y-6 lg:col-span-2">
                            <SectionCard
                                title="Opportunity details"
                                subtitle="Financial estimates, stage, and commercial metadata"
                            >
                                <DefinitionList
                                    items={[
                                        { label: 'Current stage', value: opportunity.stage?.name ?? '—' },
                                        { label: 'Opportunity status', value: <StatusBadge status={opportunity.opportunity_status ?? 'open'} /> },
                                        {
                                            label: 'Deal amount (opportunities.amount)',
                                            value: (
                                                <span className="font-mono text-base font-bold text-foreground">
                                                    {currency} {estimatedAmount.toLocaleString()}
                                                </span>
                                            ),
                                        },
                                        {
                                            label: 'Win probability',
                                            value: opportunity.probability !== null && opportunity.probability !== undefined
                                                ? `${opportunity.probability}%`
                                                : '—',
                                        },
                                        { label: 'Expected close date', value: opportunity.expected_close_date ?? '—' },
                                        { label: 'Actual close date', value: opportunity.actual_close_date ?? '—' },
                                    ]}
                                />
                            </SectionCard>

                            <SectionCard
                                title="Quoted products snapshot"
                                subtitle="Historical product snapshot frozen at quote time · Total line items do not overwrite opportunity amount"
                                actions={
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        onClick={() => setQuoteDrawerOpen(true)}
                                        className="gap-1.5"
                                    >
                                        <Package className="size-3.5" />
                                        <span>{lineItems.length > 0 ? 'Edit Products' : 'Add Products'}</span>
                                    </Button>
                                }
                            >
                                {lineItems.length > 0 ? (
                                    <div className="space-y-4">
                                        <div className="overflow-x-auto rounded-xl border border-border">
                                            <table className="w-full text-left text-sm">
                                                <thead className="border-b border-border bg-(--ait-card-header-well) text-[11px] font-bold uppercase tracking-[0.06em] text-muted-foreground">
                                                    <tr>
                                                        <th className="py-3 pr-4 pl-4">Description / Product</th>
                                                        <th className="py-3 px-4 text-right">Quantity</th>
                                                        <th className="py-3 px-4 text-right">Unit Price</th>
                                                        <th className="py-3 px-4 text-right">Discount</th>
                                                        <th className="py-3 pr-4 pl-4 text-right">Total</th>
                                                    </tr>
                                                </thead>
                                                <tbody className="divide-y divide-border bg-card">
                                                    {lineItems.map((line, idx) => {
                                                        const qty = Number(line.quantity || 0);
                                                        const price = Number(line.unit_price || 0);
                                                        const discount = Number(line.discount_amount || 0);
                                                        const total = line.line_total !== undefined && line.line_total !== null
                                                            ? Number(line.line_total)
                                                            : Math.max(0, qty * price - discount);

                                                        return (
                                                            <tr key={line.id ?? idx} className="hover:bg-muted/40 transition-colors">
                                                                <td className="py-3 pr-4 pl-4 text-foreground">
                                                                    <div className="font-semibold">
                                                                        {line.description || line.product_name || 'Quotation item'}
                                                                    </div>
                                                                    {line.product_sku && (
                                                                        <div className="font-mono text-xs text-muted-foreground">
                                                                            SKU: {line.product_sku}
                                                                        </div>
                                                                    )}
                                                                </td>
                                                                <td className="py-3 px-4 text-right font-medium text-foreground">{qty}</td>
                                                                <td className="py-3 px-4 text-right font-mono text-muted-foreground">
                                                                    {(line.currency_code ?? currency)} {price.toFixed(2)}
                                                                </td>
                                                                <td className="py-3 px-4 text-right font-mono text-muted-foreground">
                                                                    {discount > 0 ? `${discount.toFixed(2)}` : '—'}
                                                                </td>
                                                                <td className="py-3 pr-4 pl-4 text-right font-mono font-semibold text-foreground">
                                                                    {(line.currency_code ?? currency)} {total.toFixed(2)}
                                                                </td>
                                                            </tr>
                                                        );
                                                    })}
                                                </tbody>
                                            </table>
                                        </div>

                                        <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-border bg-(--ait-card-header-well) p-4 text-xs">
                                            <span className="text-muted-foreground">
                                                Quoted Line Items Total: <strong className="font-mono font-bold text-foreground text-sm">{currency} {lineItemsTotal.toFixed(2)}</strong>
                                            </span>
                                            <span className="text-muted-foreground">
                                                Independent Opportunity Amount: <strong className="font-mono font-bold text-primary text-sm">{currency} {estimatedAmount.toLocaleString()}</strong>
                                            </span>
                                        </div>
                                    </div>
                                ) : (
                                    <div className="rounded-xl border border-dashed border-border bg-card p-8 text-center">
                                        <Package className="mx-auto size-9 text-muted-foreground/60 mb-2" />
                                        <h3 className="text-sm font-semibold text-foreground">No quoted items attached</h3>
                                        <p className="mt-1 text-xs text-muted-foreground max-w-sm mx-auto">
                                            Add itemized products with frozen historical unit prices without altering the deal's primary amount.
                                        </p>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            onClick={() => setQuoteDrawerOpen(true)}
                                            className="mt-4 gap-1.5"
                                        >
                                            <Plus className="size-3.5" />
                                            <span>Add Quoted Products</span>
                                        </Button>
                                    </div>
                                )}
                            </SectionCard>

                            {opportunity.notes && (
                                <SectionCard title="Notes & background">
                                    <p className="whitespace-pre-line text-sm text-foreground">{opportunity.notes}</p>
                                </SectionCard>
                            )}

                            {Object.keys(customFields).length > 0 && (
                                <SectionCard title="Custom fields" subtitle="User-defined attributes">
                                    <DefinitionList items={Object.entries(customFields).map(([label, value]) => ({ label, value: String(value ?? '—') }))} />
                                </SectionCard>
                            )}
                        </div>

                        <div className="space-y-6">
                            {allowedStages.length > 0 && (
                                <SectionCard
                                    title="Move stage"
                                    subtitle="Advance opportunity through pipeline gating"
                                >
                                    <form onSubmit={transition} className="space-y-4">
                                        <FormField label="Next stage" htmlFor="pipeline_stage_id" required error={form.errors.pipeline_stage_id}>
                                            <Select
                                                id="pipeline_stage_id"
                                                value={form.data.pipeline_stage_id}
                                                onChange={(e) => form.setData('pipeline_stage_id', e.target.value)}
                                            >
                                                <option value="">Select next stage…</option>
                                                {allowedStages.map((stage) => (
                                                    <option key={stage.id} value={stage.id}>
                                                        {stage.name}
                                                    </option>
                                                ))}
                                            </Select>
                                        </FormField>
                                        <FormField label="Stage Transition Note" htmlFor="note" error={form.errors.note}>
                                            <Textarea
                                                id="note"
                                                value={form.data.note}
                                                placeholder="Provide context for this stage change…"
                                                onChange={(e) => form.setData('note', e.target.value)}
                                            />
                                        </FormField>
                                        <Button type="submit" variant="primary" loading={form.processing} className="w-full">
                                            Update stage
                                        </Button>
                                    </form>
                                </SectionCard>
                            )}

                            <SectionCard title="Associated entities">
                                <DefinitionList
                                    items={[
                                        {
                                            label: 'Customer account',
                                            value: opportunity.customer ? (
                                                <Link href={`/crm/customers/${opportunity.customer.id}`} className="font-semibold text-primary hover:underline">
                                                    {opportunity.customer.number}
                                                </Link>
                                            ) : (
                                                '—'
                                            ),
                                        },
                                        {
                                            label: 'Organization',
                                            value: opportunity.organization ? (
                                                <Link href={`/crm/organizations/${opportunity.organization.id}`} className="font-semibold text-primary hover:underline">
                                                    {opportunity.organization.name}
                                                </Link>
                                            ) : (
                                                '—'
                                            ),
                                        },
                                        { label: 'Assigned owner', value: opportunity.owner?.name ?? 'Unassigned' },
                                    ]}
                                />
                            </SectionCard>
                        </div>
                    </div>
                )}

                {activeTab === 'quotes' && (
                    <SectionCard
                        title="Quoted Products Snapshot"
                        subtitle="Frozen product snapshot at quote time · Line item totals do not overwrite opportunity amount"
                        actions={
                            <Button
                                type="button"
                                variant="primary"
                                onClick={() => setQuoteDrawerOpen(true)}
                                className="gap-2"
                            >
                                <Package className="size-4" />
                                <span>Manage Products</span>
                            </Button>
                        }
                    >
                        {lineItems.length > 0 ? (
                            <div className="space-y-4">
                                <div className="overflow-x-auto rounded-xl border border-border">
                                    <table className="w-full text-left text-sm">
                                        <thead className="border-b border-border bg-(--ait-card-header-well) text-[11px] font-bold uppercase tracking-[0.06em] text-muted-foreground">
                                            <tr>
                                                <th className="py-3 pr-4 pl-4">Description / Product</th>
                                                <th className="py-3 px-4 text-right">Quantity</th>
                                                <th className="py-3 px-4 text-right">Unit Price</th>
                                                <th className="py-3 px-4 text-right">Discount</th>
                                                <th className="py-3 pr-4 pl-4 text-right">Total</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-border bg-card">
                                            {lineItems.map((line, idx) => {
                                                const qty = Number(line.quantity || 0);
                                                const price = Number(line.unit_price || 0);
                                                const discount = Number(line.discount_amount || 0);
                                                const total = line.line_total !== undefined && line.line_total !== null
                                                    ? Number(line.line_total)
                                                    : Math.max(0, qty * price - discount);

                                                return (
                                                    <tr key={line.id ?? idx} className="hover:bg-muted/40 transition-colors">
                                                        <td className="py-3 pr-4 pl-4 text-foreground">
                                                            <div className="font-semibold">
                                                                {line.description || line.product_name || 'Quotation item'}
                                                            </div>
                                                            {line.product_sku && (
                                                                <div className="font-mono text-xs text-muted-foreground">
                                                                    SKU: {line.product_sku}
                                                                </div>
                                                            )}
                                                        </td>
                                                        <td className="py-3 px-4 text-right font-medium text-foreground">{qty}</td>
                                                        <td className="py-3 px-4 text-right font-mono text-muted-foreground">
                                                            {(line.currency_code ?? currency)} {price.toFixed(2)}
                                                        </td>
                                                        <td className="py-3 px-4 text-right font-mono text-muted-foreground">
                                                            {discount > 0 ? `${discount.toFixed(2)}` : '—'}
                                                        </td>
                                                        <td className="py-3 pr-4 pl-4 text-right font-mono font-semibold text-foreground">
                                                            {(line.currency_code ?? currency)} {total.toFixed(2)}
                                                        </td>
                                                    </tr>
                                                );
                                            })}
                                        </tbody>
                                    </table>
                                </div>

                                <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-border bg-(--ait-card-header-well) p-4 text-xs">
                                    <span className="text-muted-foreground">
                                        Quoted Line Items Total: <strong className="font-mono font-bold text-foreground text-sm">{currency} {lineItemsTotal.toFixed(2)}</strong>
                                    </span>
                                    <span className="text-muted-foreground">
                                        Independent Opportunity Amount: <strong className="font-mono font-bold text-primary text-sm">{currency} {estimatedAmount.toLocaleString()}</strong>
                                    </span>
                                </div>
                            </div>
                        ) : (
                            <div className="rounded-xl border border-dashed border-border bg-card p-12 text-center">
                                <Package className="mx-auto size-10 text-muted-foreground/60 mb-2" />
                                <h3 className="text-base font-semibold text-foreground">No quoted line items</h3>
                                <p className="mt-1 text-xs text-muted-foreground max-w-sm mx-auto">
                                    Add product line items with unit price snapshots to prepare this deal for quoting.
                                </p>
                                <Button
                                    type="button"
                                    variant="primary"
                                    onClick={() => setQuoteDrawerOpen(true)}
                                    className="mt-4 gap-1.5"
                                >
                                    <Plus className="size-4" />
                                    <span>Add Products</span>
                                </Button>
                            </div>
                        )}
                    </SectionCard>
                )}

                {activeTab === 'activities' && (
                    <SectionCard
                        title="Associated Activities"
                        subtitle="Meetings, calls, tasks, and follow-ups"
                        actions={
                            <ButtonLink
                                href={`/crm/activities/create?type=meeting&related_type=opportunity&related_id=${opportunity.id}`}
                                variant="primary"
                                size="sm"
                            >
                                Schedule Activity
                            </ButtonLink>
                        }
                    >
                        <RelatedActivities activities={activities} relatedType="opportunity" relatedId={opportunity.id} />
                    </SectionCard>
                )}

                {activeTab === 'history' && (
                    <div className="space-y-6">
                        <SectionCard
                            title="Stage History"
                            subtitle="Chronological stage progression audit trail"
                        >
                            {opportunity.stage_histories && opportunity.stage_histories.length > 0 ? (
                                <ul className="divide-y divide-border text-sm">
                                    {opportunity.stage_histories.map((sh) => (
                                        <li key={sh.id} className="flex flex-wrap items-center justify-between gap-3 py-3">
                                            <div className="space-y-0.5">
                                                <div className="font-semibold text-foreground">
                                                    Transitioned to {sh.to_stage?.name ?? 'Unknown stage'}
                                                </div>
                                                {sh.note && (
                                                    <div className="text-xs text-muted-foreground">
                                                        Note: {sh.note}
                                                    </div>
                                                )}
                                            </div>
                                            <div className="text-xs text-muted-foreground">
                                                {sh.created_at ?? '—'}
                                            </div>
                                        </li>
                                    ))}
                                </ul>
                            ) : (
                                <p className="text-xs text-muted-foreground">No stage history recorded yet.</p>
                            )}
                        </SectionCard>

                        <AuditHistory type="opportunity" id={opportunity.id} />
                    </div>
                )}
            </div>

            <OpportunityQuoteDrawer
                open={quoteDrawerOpen}
                onClose={() => setQuoteDrawerOpen(false)}
                opportunity={opportunity}
                products={products}
            />
        </>
    );
}

OpportunityShow.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
