import { Head, Link, useForm } from '@inertiajs/react';
import { type FormEvent, type ReactNode } from 'react';
import PageHeader from '../../../components/common/page-header';
import FormSection from '../../../components/crm/form-section';
import { Button } from '../../../components/shadcn/button';
import { Input } from '../../../components/shadcn/input';
import { Textarea } from '../../../components/shadcn/textarea';
import AppLayout from '../../../layouts/app-layout';

type Option = { id: number; name: string };

type CampaignData = {
    id: number;
    number: string;
    name: string;
    code: string | null;
    type: string;
    channel: string | null;
    objective: string | null;
    status: string;
    owner_id: number;
    assigned_to_id: number | null;
    project_id: number | null;
    start_date: string | null;
    end_date: string | null;
    currency: string;
    planned_budget: string | number;
    actual_spend: string | number;
    target_audience_summary: string | null;
    target_segment_id: number | null;
};

type Props = {
    campaign: CampaignData;
    users: Option[];
    projects: Option[];
    segments: { id: number; name: string; entity_type: string }[];
    currencies: { value: string; label: string }[];
    types: { value: string; label: string }[];
    statuses: { value: string; label: string }[];
};

export default function CampaignEdit({
    campaign,
    users = [],
    projects = [],
    segments = [],
    currencies = [],
    types = [],
    statuses = [],
}: Props) {
    const { data, setData, put, processing, errors } = useForm({
        name: campaign.name || '',
        code: campaign.code || '',
        type: campaign.type || 'email',
        channel: campaign.channel || '',
        objective: campaign.objective || '',
        status: campaign.status || 'draft',
        owner_id: campaign.owner_id ? String(campaign.owner_id) : '',
        assigned_to_id: campaign.assigned_to_id ? String(campaign.assigned_to_id) : '',
        project_id: campaign.project_id ? String(campaign.project_id) : '',
        start_date: campaign.start_date ? campaign.start_date.substring(0, 10) : '',
        end_date: campaign.end_date ? campaign.end_date.substring(0, 10) : '',
        currency: campaign.currency || 'ETB',
        planned_budget: String(campaign.planned_budget ?? '0'),
        actual_spend: String(campaign.actual_spend ?? '0'),
        target_audience_summary: campaign.target_audience_summary || '',
        target_segment_id: campaign.target_segment_id ? String(campaign.target_segment_id) : '',
    });

    function submit(e: FormEvent) {
        e.preventDefault();
        put(`/crm/campaigns/${campaign.id}`);
    }

    return (
        <div className="w-full space-y-6">
            <Head title={`Edit Campaign — ${campaign.name}`} />

            <PageHeader
                breadcrumbs={[
                    { label: 'CRM' },
                    { label: 'Campaigns', href: '/crm/campaigns' },
                    { label: campaign.name, href: `/crm/campaigns/${campaign.id}` },
                    { label: 'Edit' },
                ]}
                title={`Edit Campaign: ${campaign.name}`}
                description={`Editing campaign number ${campaign.number}.`}
                actions={
                    <div className="flex items-center gap-2">
                        <Button variant="outline" asChild className="rounded-xl border-[#C8DCF8] bg-white text-[#0A1F44]">
                            <Link href={`/crm/campaigns/${campaign.id}`}>Cancel</Link>
                        </Button>
                        <Button
                            type="button"
                            onClick={submit}
                            disabled={processing}
                            className="rounded-xl bg-[#0057C6] text-white hover:bg-[#00449E] shadow-sm font-semibold"
                        >
                            {processing ? 'Saving...' : 'Save Changes'}
                        </Button>
                    </div>
                }
            />

            <form onSubmit={submit} className="w-full space-y-6">
                {/* 1. Identity & Objectives */}
                <FormSection title="Campaign Identity & Objective">
                    <div className="grid gap-4 md:grid-cols-2">
                        <div className="space-y-1.5 md:col-span-2">
                            <label htmlFor="name" className="text-sm font-semibold text-foreground">
                                Campaign Name *
                            </label>
                            <Input
                                id="name"
                                value={data.name}
                                onChange={(e) => setData('name', e.target.value)}
                                placeholder="e.g. Q4 Enterprise Cloud Solution Launch"
                                className="h-10 rounded-xl"
                            />
                            {errors.name && <p className="text-xs text-destructive">{errors.name}</p>}
                        </div>

                        <div className="space-y-1.5">
                            <label htmlFor="code" className="text-sm font-semibold text-foreground">
                                Campaign Tracking Code
                            </label>
                            <Input
                                id="code"
                                value={data.code}
                                onChange={(e) => setData('code', e.target.value.toUpperCase())}
                                placeholder="e.g. CLOUD-2026-Q4"
                                className="h-10 rounded-xl uppercase font-mono text-xs"
                            />
                            <p className="text-[11px] text-muted-foreground">Used for UTM tracking (`utm_campaign={data.code || 'CODE'}`).</p>
                            {errors.code && <p className="text-xs text-destructive">{errors.code}</p>}
                        </div>

                        <div className="space-y-1.5">
                            <label htmlFor="status" className="text-sm font-semibold text-foreground">
                                Status *
                            </label>
                            <select
                                id="status"
                                value={data.status}
                                onChange={(e) => setData('status', e.target.value)}
                                className="h-10 w-full rounded-xl border border-input bg-background px-3 text-sm focus:border-primary focus:outline-none focus:ring-1 focus:ring-primary"
                            >
                                {statuses.map((s) => (
                                    <option key={s.value} value={s.value}>
                                        {s.label}
                                    </option>
                                ))}
                            </select>
                            {errors.status && <p className="text-xs text-destructive">{errors.status}</p>}
                        </div>

                        <div className="space-y-1.5">
                            <label htmlFor="type" className="text-sm font-semibold text-foreground">
                                Campaign Type *
                            </label>
                            <select
                                id="type"
                                value={data.type}
                                onChange={(e) => setData('type', e.target.value)}
                                className="h-10 w-full rounded-xl border border-input bg-background px-3 text-sm focus:border-primary focus:outline-none focus:ring-1 focus:ring-primary"
                            >
                                {types.map((t) => (
                                    <option key={t.value} value={t.value}>
                                        {t.label}
                                    </option>
                                ))}
                            </select>
                            {errors.type && <p className="text-xs text-destructive">{errors.type}</p>}
                        </div>

                        <div className="space-y-1.5">
                            <label htmlFor="channel" className="text-sm font-semibold text-foreground">
                                Specific Channel / Platform
                            </label>
                            <Input
                                id="channel"
                                value={data.channel}
                                onChange={(e) => setData('channel', e.target.value)}
                                placeholder="e.g. Google Ads, LinkedIn Sponsored Content, Mailchimp"
                                className="h-10 rounded-xl"
                            />
                            {errors.channel && <p className="text-xs text-destructive">{errors.channel}</p>}
                        </div>

                        <div className="space-y-1.5 md:col-span-2">
                            <label htmlFor="objective" className="text-sm font-semibold text-foreground">
                                Strategic Objective
                            </label>
                            <Textarea
                                id="objective"
                                rows={2}
                                value={data.objective}
                                onChange={(e) => setData('objective', e.target.value)}
                                placeholder="Primary commercial objective (e.g. Acquire 50 SQLs for the new manufacturing suite)..."
                                className="rounded-xl"
                            />
                            {errors.objective && <p className="text-xs text-destructive">{errors.objective}</p>}
                        </div>
                    </div>
                </FormSection>

                {/* 2. Schedule, Budget & Financials */}
                <FormSection title="Schedule & Financial Budget">
                    <div className="grid gap-4 md:grid-cols-3">
                        <div className="space-y-1.5">
                            <label htmlFor="start_date" className="text-sm font-semibold text-foreground">
                                Start Date
                            </label>
                            <Input
                                id="start_date"
                                type="date"
                                value={data.start_date}
                                onChange={(e) => setData('start_date', e.target.value)}
                                className="h-10 rounded-xl"
                            />
                            {errors.start_date && <p className="text-xs text-destructive">{errors.start_date}</p>}
                        </div>

                        <div className="space-y-1.5">
                            <label htmlFor="end_date" className="text-sm font-semibold text-foreground">
                                End Date
                            </label>
                            <Input
                                id="end_date"
                                type="date"
                                value={data.end_date}
                                onChange={(e) => setData('end_date', e.target.value)}
                                className="h-10 rounded-xl"
                            />
                            {errors.end_date && <p className="text-xs text-destructive">{errors.end_date}</p>}
                        </div>

                        <div className="space-y-1.5">
                            <label htmlFor="currency" className="text-sm font-semibold text-foreground">
                                Currency *
                            </label>
                            <select
                                id="currency"
                                value={data.currency}
                                onChange={(e) => setData('currency', e.target.value)}
                                className="h-10 w-full rounded-xl border border-input bg-background px-3 text-sm focus:border-primary focus:outline-none focus:ring-1 focus:ring-primary"
                            >
                                {currencies.map((c) => (
                                    <option key={c.value} value={c.value}>
                                        {c.label}
                                    </option>
                                ))}
                            </select>
                            {errors.currency && <p className="text-xs text-destructive">{errors.currency}</p>}
                        </div>

                        <div className="space-y-1.5">
                            <label htmlFor="planned_budget" className="text-sm font-semibold text-foreground">
                                Planned Budget ({data.currency})
                            </label>
                            <Input
                                id="planned_budget"
                                type="number"
                                step="0.01"
                                min="0"
                                value={data.planned_budget}
                                onChange={(e) => setData('planned_budget', e.target.value)}
                                className="h-10 rounded-xl"
                            />
                            {errors.planned_budget && <p className="text-xs text-destructive">{errors.planned_budget}</p>}
                        </div>

                        <div className="space-y-1.5">
                            <label htmlFor="actual_spend" className="text-sm font-semibold text-foreground">
                                Actual Spend ({data.currency})
                            </label>
                            <Input
                                id="actual_spend"
                                type="number"
                                step="0.01"
                                min="0"
                                value={data.actual_spend}
                                onChange={(e) => setData('actual_spend', e.target.value)}
                                className="h-10 rounded-xl"
                            />
                            {errors.actual_spend && <p className="text-xs text-destructive">{errors.actual_spend}</p>}
                        </div>
                    </div>
                </FormSection>

                {/* 3. Audience & Target Segment */}
                <FormSection title="Audience Targeting & Segment">
                    <div className="grid gap-4 md:grid-cols-2">
                        <div className="space-y-1.5">
                            <label htmlFor="target_segment_id" className="text-sm font-semibold text-foreground">
                                Target CRM Segment
                            </label>
                            <select
                                id="target_segment_id"
                                value={data.target_segment_id}
                                onChange={(e) => setData('target_segment_id', e.target.value)}
                                className="h-10 w-full rounded-xl border border-input bg-background px-3 text-sm focus:border-primary focus:outline-none focus:ring-1 focus:ring-primary"
                            >
                                <option value="">None / Open Audience</option>
                                {segments.map((seg) => (
                                    <option key={seg.id} value={seg.id}>
                                        {seg.name} ({seg.entity_type})
                                    </option>
                                ))}
                            </select>
                            <p className="text-[11px] text-muted-foreground">Attach a defined dynamic or static audience segment.</p>
                            {errors.target_segment_id && <p className="text-xs text-destructive">{errors.target_segment_id}</p>}
                        </div>

                        <div className="space-y-1.5">
                            <label htmlFor="project_id" className="text-sm font-semibold text-foreground">
                                Associated Host Project
                            </label>
                            <select
                                id="project_id"
                                value={data.project_id}
                                onChange={(e) => setData('project_id', e.target.value)}
                                className="h-10 w-full rounded-xl border border-input bg-background px-3 text-sm focus:border-primary focus:outline-none focus:ring-1 focus:ring-primary"
                            >
                                <option value="">None / Standalone Marketing</option>
                                {projects.map((p) => (
                                    <option key={p.id} value={p.id}>
                                        {p.name}
                                    </option>
                                ))}
                            </select>
                            {errors.project_id && <p className="text-xs text-destructive">{errors.project_id}</p>}
                        </div>

                        <div className="space-y-1.5 md:col-span-2">
                            <label htmlFor="target_audience_summary" className="text-sm font-semibold text-foreground">
                                Target Audience Summary / Persona
                            </label>
                            <Textarea
                                id="target_audience_summary"
                                rows={2}
                                value={data.target_audience_summary}
                                onChange={(e) => setData('target_audience_summary', e.target.value)}
                                placeholder="Describe ICP criteria: e.g. IT Directors in FinTech with 50-250 employees..."
                                className="rounded-xl"
                            />
                            {errors.target_audience_summary && <p className="text-xs text-destructive">{errors.target_audience_summary}</p>}
                        </div>
                    </div>
                </FormSection>

                {/* 4. Ownership & Governance */}
                <FormSection title="Ownership & Assignment">
                    <div className="grid gap-4 md:grid-cols-2">
                        <div className="space-y-1.5">
                            <label htmlFor="owner_id" className="text-sm font-semibold text-foreground">
                                Campaign Owner *
                            </label>
                            <select
                                id="owner_id"
                                value={data.owner_id}
                                onChange={(e) => setData('owner_id', e.target.value)}
                                className="h-10 w-full rounded-xl border border-input bg-background px-3 text-sm focus:border-primary focus:outline-none focus:ring-1 focus:ring-primary"
                            >
                                <option value="">Select owner...</option>
                                {users.map((u) => (
                                    <option key={u.id} value={u.id}>
                                        {u.name}
                                    </option>
                                ))}
                            </select>
                            {errors.owner_id && <p className="text-xs text-destructive">{errors.owner_id}</p>}
                        </div>

                        <div className="space-y-1.5">
                            <label htmlFor="assigned_to_id" className="text-sm font-semibold text-foreground">
                                Campaign Assignee / Specialist
                            </label>
                            <select
                                id="assigned_to_id"
                                value={data.assigned_to_id}
                                onChange={(e) => setData('assigned_to_id', e.target.value)}
                                className="h-10 w-full rounded-xl border border-input bg-background px-3 text-sm focus:border-primary focus:outline-none focus:ring-1 focus:ring-primary"
                            >
                                <option value="">Unassigned</option>
                                {users.map((u) => (
                                    <option key={u.id} value={u.id}>
                                        {u.name}
                                    </option>
                                ))}
                            </select>
                            {errors.assigned_to_id && <p className="text-xs text-destructive">{errors.assigned_to_id}</p>}
                        </div>
                    </div>
                </FormSection>

                <div className="flex items-center justify-end gap-3 pt-4 border-t border-border">
                    <Button variant="outline" asChild className="rounded-xl border-[#C8DCF8] bg-white text-[#0A1F44]">
                        <Link href={`/crm/campaigns/${campaign.id}`}>Cancel</Link>
                    </Button>
                    <Button
                        type="submit"
                        disabled={processing}
                        className="rounded-xl bg-[#0057C6] px-6 text-white hover:bg-[#00449E] shadow-sm font-semibold"
                    >
                        {processing ? 'Saving...' : 'Save Changes'}
                    </Button>
                </div>
            </form>
        </div>
    );
}

CampaignEdit.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;

