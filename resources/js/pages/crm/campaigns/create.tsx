import { Head, Link, useForm } from '@inertiajs/react';
import { type FormEvent, type ReactNode } from 'react';
import PageHeader from '../../../components/common/page-header';
import { SearchableSelect } from '../../../components/common/searchable-select';
import FormSection from '../../../components/crm/form-section';
import { Button } from '../../../components/shadcn/button';
import { Input } from '../../../components/shadcn/input';
import { Textarea } from '../../../components/shadcn/textarea';
import AppLayout from '../../../layouts/app-layout';

type Option = { id: number; name: string };

type Props = {
    users: Option[];
    projects: Option[];
    segments: { id: number; name: string; entity_type: string }[];
    currencies: { value: string; label: string }[];
    defaultCurrency?: string;
    types: { value: string; label: string }[];
    statuses: { value: string; label: string }[];
    can_assign?: boolean;
    currentUserId?: number | null;
};

export default function CampaignCreate({
    users = [],
    projects = [],
    segments = [],
    currencies = [],
    types = [],
    statuses = [],
    defaultCurrency = 'ETB',
    can_assign = false,
    currentUserId = null,
}: Props) {
    const { data, setData, post, processing, errors } = useForm({
        name: '',
        code: '',
        type: types[0]?.value || '',
        channel: '',
        objective: '',
        status: statuses[0]?.value || 'draft',
        owner_id: currentUserId ? String(currentUserId) : users[0]?.id ? String(users[0].id) : '',
        assigned_to_id: '',
        project_id: '',
        start_date: '',
        end_date: '',
        currency: defaultCurrency || currencies[0]?.value || 'ETB',
        planned_budget: '0',
        actual_spend: '0',
        target_audience_summary: '',
        target_segment_id: '',
    });

    function submit(e: FormEvent) {
        e.preventDefault();
        post('/crm/campaigns');
    }

    return (
        <div className="w-full space-y-6">
            <Head title="New Campaign" />

            <PageHeader
                breadcrumbs={[
                    { label: 'CRM' },
                    { label: 'Campaigns', href: '/crm/campaigns' },
                    { label: 'New Campaign' },
                ]}
                title="New Campaign"
                description="Fields marked * are required."
                actions={
                    <Button variant="outline" asChild className="rounded-xl border-[#C8DCF8] bg-white text-[#0A1F44]">
                        <Link href="/crm/campaigns">Back</Link>
                    </Button>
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
                                className="h-10 w-full rounded-xl border border-input bg-card px-3 text-sm text-foreground outline-none"
                            >
                                {statuses.map((s) => (
                                    <option key={s.value} value={s.value}>
                                        {s.label}
                                    </option>
                                ))}
                            </select>
                            {errors.status && <p className="text-xs text-destructive">{errors.status}</p>}
                        </div>

                        <div className="space-y-1.5 md:col-span-2">
                            <label htmlFor="objective" className="text-sm font-semibold text-foreground">
                                Campaign Objective
                            </label>
                            <Textarea
                                id="objective"
                                value={data.objective}
                                onChange={(e) => setData('objective', e.target.value)}
                                placeholder="State the commercial purpose, target pipeline, and key performance indicators."
                                rows={3}
                                className="rounded-xl"
                            />
                            {errors.objective && <p className="text-xs text-destructive">{errors.objective}</p>}
                        </div>
                    </div>
                </FormSection>

                {/* 2. Channel & Schedule */}
                <FormSection title="Channel & Timing">
                    <div className="grid gap-4 md:grid-cols-2">
                        <div className="space-y-1.5">
                            <label htmlFor="type" className="text-sm font-semibold text-foreground">
                                Campaign Type *
                            </label>
                            <select
                                id="type"
                                value={data.type}
                                onChange={(e) => setData('type', e.target.value)}
                                className="h-10 w-full rounded-xl border border-input bg-card px-3 text-sm text-foreground outline-none"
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
                                placeholder="e.g. LinkedIn Ads, Google Search, Industry Summit 2026"
                                className="h-10 rounded-xl"
                            />
                            {errors.channel && <p className="text-xs text-destructive">{errors.channel}</p>}
                        </div>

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
                    </div>
                </FormSection>

                {/* 3. Budget & Spend */}
                <FormSection title="Financials & Budgeting">
                    <div className="grid gap-4 md:grid-cols-3">
                        <div className="space-y-1.5">
                            <label htmlFor="currency" className="text-sm font-semibold text-foreground">
                                Currency *
                            </label>
                            <select
                                id="currency"
                                value={data.currency}
                                onChange={(e) => setData('currency', e.target.value)}
                                className="h-10 w-full rounded-xl border border-input bg-card px-3 text-sm text-foreground outline-none"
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
                                Planned Budget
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
                                Initial Actual Spend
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

                {/* 4. Audience Targeting & Ownership */}
                <FormSection title="Audience Targeting & Ownership">
                    <div className="grid gap-4 md:grid-cols-2">
                        {can_assign && (
                            <>
                                <div className="space-y-1.5">
                                    <label htmlFor="owner_id" className="text-sm font-semibold text-foreground">
                                        Campaign Owner *
                                    </label>
                                    <SearchableSelect
                                        id="owner_id"
                                        options={users.map((u) => ({ value: String(u.id), label: u.name }))}
                                        value={data.owner_id}
                                        onChange={(val) => setData('owner_id', val)}
                                        placeholder="Select owner..."
                                        searchPlaceholder="Search users…"
                                        hasError={!!errors.owner_id}
                                    />
                                    {errors.owner_id && <p className="text-xs text-destructive">{errors.owner_id}</p>}
                                </div>

                                <div className="space-y-1.5">
                                    <label htmlFor="assigned_to_id" className="text-sm font-semibold text-foreground">
                                        Secondary Assignee
                                    </label>
                                    <SearchableSelect
                                        id="assigned_to_id"
                                        options={users.map((u) => ({ value: String(u.id), label: u.name }))}
                                        value={data.assigned_to_id}
                                        onChange={(val) => setData('assigned_to_id', val)}
                                        placeholder="Unassigned"
                                        searchPlaceholder="Search users…"
                                        clearable
                                        hasError={!!errors.assigned_to_id}
                                    />
                                    {errors.assigned_to_id && <p className="text-xs text-destructive">{errors.assigned_to_id}</p>}
                                </div>
                            </>
                        )}

                        <div className="space-y-1.5">
                            <label htmlFor="target_segment_id" className="text-sm font-semibold text-foreground">
                                Target Audience Segment
                            </label>
                            <select
                                id="target_segment_id"
                                value={data.target_segment_id}
                                onChange={(e) => setData('target_segment_id', e.target.value)}
                                className="h-10 w-full rounded-xl border border-input bg-card px-3 text-sm text-foreground outline-none"
                            >
                                <option value="">No predefined segment</option>
                                {segments.map((s) => (
                                    <option key={s.id} value={s.id}>
                                        {s.name} ({s.entity_type})
                                    </option>
                                ))}
                            </select>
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
                                className="h-10 w-full rounded-xl border border-input bg-card px-3 text-sm text-foreground outline-none"
                            >
                                <option value="">None (Standalone Marketing Initiative)</option>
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
                                Target Audience Summary
                            </label>
                            <Textarea
                                id="target_audience_summary"
                                value={data.target_audience_summary}
                                onChange={(e) => setData('target_audience_summary', e.target.value)}
                                placeholder="Describe ICP criteria: company size, industry vertical, buyer persona, geographic regions."
                                rows={3}
                                className="rounded-xl"
                            />
                            {errors.target_audience_summary && <p className="text-xs text-destructive">{errors.target_audience_summary}</p>}
                        </div>
                    </div>
                </FormSection>

                {/* Form Actions */}
                <div className="flex items-center justify-end gap-3 pt-2">
                    <Button variant="outline" asChild className="rounded-xl border-[#C8DCF8] bg-white text-[#0A1F44]">
                        <Link href="/crm/campaigns">Cancel</Link>
                    </Button>
                    <Button
                        type="submit"
                        disabled={processing}
                        className="rounded-xl bg-[linear-gradient(135deg,#0057C6_0%,#1E88E5_100%)] text-white font-semibold shadow-glow hover:opacity-95"
                    >
                        {processing ? 'Creating Campaign...' : 'Create Campaign'}
                    </Button>
                </div>
            </form>
        </div>
    );
}

CampaignCreate.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;

