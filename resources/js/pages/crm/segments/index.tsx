import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    Activity,
    CheckCircle2,
    Database,
    Eye,
    Filter,
    Layers,
    Plus,
    RefreshCw,
    Search,
    Trash2,
    Users,
    X,
} from 'lucide-react';
import { type FormEvent, type ReactNode, useState } from 'react';
import ModuleSubnav from '../../../components/common/module-subnav';
import PageHeader from '../../../components/common/page-header';
import Pagination from '../../../components/common/pagination';
import { Button } from '../../../components/shadcn/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '../../../components/shadcn/dialog';
import { Input } from '../../../components/shadcn/input';
import { Textarea } from '../../../components/shadcn/textarea';
import AppLayout from '../../../layouts/app-layout';
import type { Paginated } from '../../../types/crm';

type Segment = {
    id: number;
    name: string;
    description: string | null;
    entity_type: 'lead' | 'contact' | 'customer' | 'organization';
    segment_type: 'dynamic' | 'static';
    filter_rules_json: Record<string, any> | null;
    owner_id: number;
    is_active: boolean;
    created_at: string;
    owner?: { id: number; name: string };
    members_count: number;
    evaluated_count: number;
};

type Props = {
    segments: Paginated<Segment>;
    filters: {
        entity_type?: string;
    };
    sources: { id: number; name: string }[];
    campaigns: { id: number; name: string; number: string }[];
    statuses: { code: string; name: string }[];
    entityTypes: { value: string; label: string }[];
};

export default function SegmentsIndex({
    segments,
    filters,
    sources = [],
    campaigns = [],
    statuses = [],
    entityTypes = [],
}: Props) {
    const [isCreateOpen, setIsCreateOpen] = useState(false);
    const [previewSegment, setPreviewSegment] = useState<Segment | null>(null);
    const [previewLoading, setPreviewLoading] = useState(false);
    const [previewData, setPreviewData] = useState<any[]>([]);
    const [previewTotal, setPreviewTotal] = useState<number>(0);

    // Form state for creating segment
    const { data, setData, post, processing, reset, errors, transform } = useForm({
        name: '',
        description: '',
        entity_type: 'lead',
        segment_type: 'dynamic',
        is_active: true,
        // Rule builder fields
        rule_status: '',
        rule_source_id: '',
        rule_campaign_id: '',
        rule_score_badge: '',
        rule_industry: '',
    });

    const activeFilter = filters.entity_type || 'all';

    function handleFilterChange(type: string) {
        router.get(
            '/crm/segments',
            { entity_type: type === 'all' ? undefined : type },
            { preserveState: true, replace: true }
        );
    }

    function handleCreateSubmit(e: FormEvent) {
        e.preventDefault();

        // Build filter_rules_json
        const filterRules: Record<string, any> = {};
        if (data.rule_status) filterRules.status = data.rule_status;
        if (data.rule_source_id) filterRules.source_id = Number(data.rule_source_id);
        if (data.rule_campaign_id) filterRules.campaign_id = Number(data.rule_campaign_id);
        if (data.rule_score_badge) filterRules.score_badge = data.rule_score_badge;
        if (data.rule_industry) filterRules.industry = data.rule_industry;

        transform((currentData) => ({
            name: currentData.name,
            description: currentData.description,
            entity_type: currentData.entity_type,
            segment_type: currentData.segment_type,
            is_active: currentData.is_active,
            filter_rules_json: currentData.segment_type === 'dynamic' ? filterRules : {},
        }));

        post('/crm/segments', {
            onSuccess: () => {
                setIsCreateOpen(false);
                reset();
            },
        });
    }

    async function handleOpenPreview(segment: Segment) {
        setPreviewSegment(segment);
        setPreviewLoading(true);
        setPreviewData([]);

        try {
            const res = await fetch(`/crm/segments/${segment.id}`, {
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });
            if (res.ok) {
                const json = await res.json();
                setPreviewData(json.preview || []);
                setPreviewTotal(json.total_count ?? json.preview?.length ?? 0);
            }
        } catch (err) {
            console.error('Failed to preview segment', err);
        } finally {
            setPreviewLoading(false);
        }
    }

    function handleDelete(segment: Segment) {
        if (confirm(`Are you sure you want to archive segment "${segment.name}"?`)) {
            router.delete(`/crm/segments/${segment.id}`);
        }
    }

    // KPI Counts
    const totalSegments = segments.total;
    const dynamicCount = segments.data.filter((s) => s.segment_type === 'dynamic').length;
    const staticCount = segments.data.filter((s) => s.segment_type === 'static').length;
    const activeCount = segments.data.filter((s) => s.is_active).length;

    return (
        <div className="w-full space-y-6">
            <Head title="Audience Segments — CRM" />

            <PageHeader
                breadcrumbs={[{ label: 'CRM' }, { label: 'Campaigns', href: '/crm/campaigns' }, { label: 'Audience Segments' }]}
                title="Audience Segments"
                description="Create dynamic rules-based or static cohorts across Leads, Contacts, Customers, and Organizations."
                actions={
                    <Button
                        onClick={() => setIsCreateOpen(true)}
                        className="rounded-xl bg-[#0057C6] px-4 font-semibold text-white shadow-sm hover:bg-[#00449E]"
                    >
                        <Plus className="mr-1.5 h-4 w-4" />
                        New Segment
                    </Button>
                }
            />

            {/* Shared Marketing Hub Sub-Nav (Rule 7) */}
            <ModuleSubnav module="campaigns" />

            {/* KPI Cards */}
            <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
                <div className="rounded-2xl border border-[#C8DCF8] bg-white p-4 shadow-xs">
                    <div className="flex items-center justify-between text-muted-foreground">
                        <span className="text-xs font-semibold uppercase tracking-wider">Total Segments</span>
                        <div className="rounded-lg bg-[#EEF4FB] p-2 text-[#0057C6]">
                            <Layers className="h-4 w-4" />
                        </div>
                    </div>
                    <div className="mt-2 text-2xl font-bold tracking-tight text-[#0A1F44]">{totalSegments}</div>
                    <p className="mt-0.5 text-xs text-muted-foreground">Defined audience cohorts</p>
                </div>

                <div className="rounded-2xl border border-[#C8DCF8] bg-white p-4 shadow-xs">
                    <div className="flex items-center justify-between text-muted-foreground">
                        <span className="text-xs font-semibold uppercase tracking-wider">Dynamic Rules</span>
                        <div className="rounded-lg bg-blue-50 p-2 text-blue-600">
                            <RefreshCw className="h-4 w-4" />
                        </div>
                    </div>
                    <div className="mt-2 text-2xl font-bold tracking-tight text-blue-700">{dynamicCount}</div>
                    <p className="mt-0.5 text-xs text-muted-foreground">Auto-evaluated in real time</p>
                </div>

                <div className="rounded-2xl border border-[#C8DCF8] bg-white p-4 shadow-xs">
                    <div className="flex items-center justify-between text-muted-foreground">
                        <span className="text-xs font-semibold uppercase tracking-wider">Static Lists</span>
                        <div className="rounded-lg bg-purple-50 p-2 text-purple-600">
                            <Database className="h-4 w-4" />
                        </div>
                    </div>
                    <div className="mt-2 text-2xl font-bold tracking-tight text-purple-700">{staticCount}</div>
                    <p className="mt-0.5 text-xs text-muted-foreground">Fixed membership cohorts</p>
                </div>

                <div className="rounded-2xl border border-[#C8DCF8] bg-white p-4 shadow-xs">
                    <div className="flex items-center justify-between text-muted-foreground">
                        <span className="text-xs font-semibold uppercase tracking-wider">Active</span>
                        <div className="rounded-lg bg-emerald-50 p-2 text-emerald-600">
                            <CheckCircle2 className="h-4 w-4" />
                        </div>
                    </div>
                    <div className="mt-2 text-2xl font-bold tracking-tight text-emerald-700">{activeCount}</div>
                    <p className="mt-0.5 text-xs text-muted-foreground">Available for campaign targeting</p>
                </div>
            </div>

            {/* Filter Tabs by Entity Type */}
            <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-[#C8DCF8] bg-white p-3 shadow-xs">
                <div className="flex flex-wrap items-center gap-1.5">
                    <button
                        type="button"
                        onClick={() => handleFilterChange('all')}
                        className={`rounded-xl px-3.5 py-1.5 text-xs font-semibold transition-all ${
                            activeFilter === 'all'
                                ? 'bg-[#0057C6] text-white shadow-xs'
                                : 'bg-transparent text-[#0A1F44] hover:bg-[#EEF4FB]'
                        }`}
                    >
                        All Entities
                    </button>
                    {entityTypes.map((et) => (
                        <button
                            key={et.value}
                            type="button"
                            onClick={() => handleFilterChange(et.value)}
                            className={`rounded-xl px-3.5 py-1.5 text-xs font-semibold transition-all ${
                                activeFilter === et.value
                                    ? 'bg-[#0057C6] text-white shadow-xs'
                                    : 'bg-transparent text-[#0A1F44] hover:bg-[#EEF4FB]'
                            }`}
                        >
                            {et.label}
                        </button>
                    ))}
                </div>
            </div>

            {/* Segments Table */}
            <div className="overflow-hidden rounded-2xl border border-[#C8DCF8] bg-white shadow-xs">
                <table className="w-full text-left text-sm">
                    <thead className="border-b border-[#C8DCF8] bg-[#F8FAFC] text-[11px] font-bold uppercase tracking-wider text-[#0A1F44]">
                        <tr>
                            <th className="px-5 py-3.5">Segment Name</th>
                            <th className="px-4 py-3.5">Target Entity</th>
                            <th className="px-4 py-3.5">Type</th>
                            <th className="px-4 py-3.5">Audience Size</th>
                            <th className="px-4 py-3.5">Status</th>
                            <th className="px-4 py-3.5">Owner</th>
                            <th className="px-5 py-3.5 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-[#EEF4FB]">
                        {segments.data.length === 0 ? (
                            <tr>
                                <td colSpan={7} className="px-5 py-12 text-center">
                                    <Layers className="mx-auto h-8 w-8 text-muted-foreground/40" />
                                    <p className="mt-2 font-medium text-foreground">No segments found</p>
                                    <p className="text-xs text-muted-foreground">
                                        Create dynamic rule-based or static audience segments to target in campaigns.
                                    </p>
                                    <Button
                                        onClick={() => setIsCreateOpen(true)}
                                        variant="outline"
                                        className="mt-3 rounded-xl border-[#C8DCF8] text-[#0057C6]"
                                    >
                                        <Plus className="mr-1.5 h-3.5 w-3.5" />
                                        Create First Segment
                                    </Button>
                                </td>
                            </tr>
                        ) : (
                            segments.data.map((seg) => {
                                const isDynamic = seg.segment_type === 'dynamic';
                                return (
                                    <tr key={seg.id} className="hover:bg-[#F8FAFC]/80 transition-colors">
                                        <td className="px-5 py-3.5">
                                            <div className="font-semibold text-[#0A1F44]">{seg.name}</div>
                                            {seg.description && (
                                                <div className="text-xs text-muted-foreground line-clamp-1">
                                                    {seg.description}
                                                </div>
                                            )}
                                        </td>
                                        <td className="px-4 py-3.5">
                                            <span className="inline-flex items-center rounded-lg bg-[#EEF4FB] px-2.5 py-1 text-xs font-semibold capitalize text-[#0057C6]">
                                                {seg.entity_type}s
                                            </span>
                                        </td>
                                        <td className="px-4 py-3.5">
                                            <span
                                                className={`inline-flex items-center gap-1 rounded-lg px-2.5 py-1 text-xs font-semibold ${
                                                    isDynamic
                                                        ? 'bg-blue-50 text-blue-700'
                                                        : 'bg-purple-50 text-purple-700'
                                                }`}
                                            >
                                                {isDynamic ? (
                                                    <RefreshCw className="h-3 w-3" />
                                                ) : (
                                                    <Database className="h-3 w-3" />
                                                )}
                                                {isDynamic ? 'Dynamic Rules' : 'Static List'}
                                            </span>
                                        </td>
                                        <td className="px-4 py-3.5">
                                            <div className="font-semibold text-[#0A1F44]">
                                                {seg.evaluated_count ?? seg.members_count ?? 0}
                                            </div>
                                            <div className="text-[11px] text-muted-foreground">
                                                {isDynamic ? 'live matching' : 'members'}
                                            </div>
                                        </td>
                                        <td className="px-4 py-3.5">
                                            <span
                                                className={`inline-flex items-center rounded-lg px-2.5 py-1 text-xs font-semibold ${
                                                    seg.is_active
                                                        ? 'bg-emerald-50 text-emerald-700'
                                                        : 'bg-zinc-100 text-zinc-600'
                                                }`}
                                            >
                                                {seg.is_active ? 'Active' : 'Inactive'}
                                            </span>
                                        </td>
                                        <td className="px-4 py-3.5 text-xs text-muted-foreground">
                                            {seg.owner?.name || '—'}
                                        </td>
                                        <td className="px-5 py-3.5 text-right">
                                            <div className="flex items-center justify-end gap-1.5">
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="sm"
                                                    onClick={() => handleOpenPreview(seg)}
                                                    className="h-8 rounded-lg text-[#0057C6] hover:bg-[#EEF4FB]"
                                                    title="Preview audience members"
                                                >
                                                    <Eye className="mr-1 h-3.5 w-3.5" />
                                                    Preview
                                                </Button>
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="sm"
                                                    onClick={() => handleDelete(seg)}
                                                    className="h-8 rounded-lg text-rose-600 hover:bg-rose-50"
                                                    title="Archive segment"
                                                >
                                                    <Trash2 className="h-3.5 w-3.5" />
                                                </Button>
                                            </div>
                                        </td>
                                    </tr>
                                );
                            })
                        )}
                    </tbody>
                </table>
            </div>

            {segments.data.length > 0 && (
                <Pagination links={segments.links} from={segments.from} to={segments.to} total={segments.total} />
            )}

            {/* Create Segment Dialog */}
            <Dialog open={isCreateOpen} onOpenChange={setIsCreateOpen}>
                <DialogContent className="max-w-2xl rounded-2xl bg-white p-6 shadow-xl border-[#C8DCF8]">
                    <DialogHeader>
                        <DialogTitle className="text-lg font-bold text-[#0A1F44]">Create Audience Segment</DialogTitle>
                        <DialogDescription className="text-xs text-muted-foreground">
                            Define dynamic filter criteria or a static cohort for CRM audience targeting.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={handleCreateSubmit} className="space-y-4 pt-2">
                        <div className="grid gap-3 md:grid-cols-2">
                            <div className="space-y-1 md:col-span-2">
                                <label className="text-xs font-semibold text-foreground">Segment Name *</label>
                                <Input
                                    value={data.name}
                                    onChange={(e) => setData('name', e.target.value)}
                                    placeholder="e.g. Hot Enterprise Leads — US Tech"
                                    className="h-9 rounded-xl"
                                    required
                                />
                                {errors.name && <p className="text-xs text-destructive">{errors.name}</p>}
                            </div>

                            <div className="space-y-1">
                                <label className="text-xs font-semibold text-foreground">Target Entity *</label>
                                <select
                                    value={data.entity_type}
                                    onChange={(e) => setData('entity_type', e.target.value as any)}
                                    className="h-9 w-full rounded-xl border border-input bg-background px-3 text-xs focus:border-primary focus:outline-none"
                                >
                                    <option value="lead">Leads</option>
                                    <option value="contact">Contacts</option>
                                    <option value="customer">Customers</option>
                                    <option value="organization">Organizations</option>
                                </select>
                            </div>

                            <div className="space-y-1">
                                <label className="text-xs font-semibold text-foreground">Segment Type *</label>
                                <select
                                    value={data.segment_type}
                                    onChange={(e) => setData('segment_type', e.target.value as any)}
                                    className="h-9 w-full rounded-xl border border-input bg-background px-3 text-xs focus:border-primary focus:outline-none"
                                >
                                    <option value="dynamic">Dynamic (Auto-Evaluated via Rules)</option>
                                    <option value="static">Static (Explicit Member List)</option>
                                </select>
                            </div>

                            <div className="space-y-1 md:col-span-2">
                                <label className="text-xs font-semibold text-foreground">Description</label>
                                <Textarea
                                    rows={2}
                                    value={data.description}
                                    onChange={(e) => setData('description', e.target.value)}
                                    placeholder="Purpose of this segment cohort..."
                                    className="rounded-xl text-xs"
                                />
                            </div>
                        </div>

                        {/* Dynamic Rules Builder */}
                        {data.segment_type === 'dynamic' && (
                            <div className="rounded-xl border border-[#C8DCF8] bg-[#EEF4FB]/40 p-3 space-y-3">
                                <div className="flex items-center gap-1.5 text-xs font-bold text-[#0A1F44]">
                                    <Filter className="h-3.5 w-3.5 text-[#0057C6]" />
                                    Dynamic Evaluation Rules (AND criteria)
                                </div>

                                <div className="grid gap-2.5 sm:grid-cols-2">
                                    {data.entity_type === 'lead' && (
                                        <>
                                            <div className="space-y-1">
                                                <label className="text-[11px] font-semibold text-muted-foreground">
                                                    Lead Status
                                                </label>
                                                <select
                                                    value={data.rule_status}
                                                    onChange={(e) => setData('rule_status', e.target.value)}
                                                    className="h-8 w-full rounded-lg border border-input bg-white px-2.5 text-xs"
                                                >
                                                    <option value="">Any Status</option>
                                                    {statuses.map((s) => (
                                                        <option key={s.code} value={s.code}>
                                                            {s.name}
                                                        </option>
                                                    ))}
                                                </select>
                                            </div>

                                            <div className="space-y-1">
                                                <label className="text-[11px] font-semibold text-muted-foreground">
                                                    Score Badge
                                                </label>
                                                <select
                                                    value={data.rule_score_badge}
                                                    onChange={(e) => setData('rule_score_badge', e.target.value)}
                                                    className="h-8 w-full rounded-lg border border-input bg-white px-2.5 text-xs"
                                                >
                                                    <option value="">Any Score Badge</option>
                                                    <option value="hot">Hot (75-100)</option>
                                                    <option value="warm">Warm (40-74)</option>
                                                    <option value="cold">Cold (0-39)</option>
                                                </select>
                                            </div>

                                            <div className="space-y-1">
                                                <label className="text-[11px] font-semibold text-muted-foreground">
                                                    Acquisition Source
                                                </label>
                                                <select
                                                    value={data.rule_source_id}
                                                    onChange={(e) => setData('rule_source_id', e.target.value)}
                                                    className="h-8 w-full rounded-lg border border-input bg-white px-2.5 text-xs"
                                                >
                                                    <option value="">Any Source</option>
                                                    {sources.map((src) => (
                                                        <option key={src.id} value={src.id}>
                                                            {src.name}
                                                        </option>
                                                    ))}
                                                </select>
                                            </div>

                                            <div className="space-y-1">
                                                <label className="text-[11px] font-semibold text-muted-foreground">
                                                    Associated Campaign
                                                </label>
                                                <select
                                                    value={data.rule_campaign_id}
                                                    onChange={(e) => setData('rule_campaign_id', e.target.value)}
                                                    className="h-8 w-full rounded-lg border border-input bg-white px-2.5 text-xs"
                                                >
                                                    <option value="">Any Campaign</option>
                                                    {campaigns.map((c) => (
                                                        <option key={c.id} value={c.id}>
                                                            {c.name} ({c.number})
                                                        </option>
                                                    ))}
                                                </select>
                                            </div>
                                        </>
                                    )}

                                    <div className="space-y-1 sm:col-span-2">
                                        <label className="text-[11px] font-semibold text-muted-foreground">
                                            Industry Filter
                                        </label>
                                        <Input
                                            value={data.rule_industry}
                                            onChange={(e) => setData('rule_industry', e.target.value)}
                                            placeholder="e.g. Technology, Healthcare, Manufacturing"
                                            className="h-8 rounded-lg bg-white text-xs"
                                        />
                                    </div>
                                </div>
                            </div>
                        )}

                        <DialogFooter className="pt-2">
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setIsCreateOpen(false)}
                                className="rounded-xl border-[#C8DCF8]"
                            >
                                Cancel
                            </Button>
                            <Button
                                type="submit"
                                disabled={processing}
                                className="rounded-xl bg-[#0057C6] text-white hover:bg-[#00449E] font-semibold"
                            >
                                {processing ? 'Creating...' : 'Create Segment'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Segment Preview Modal */}
            <Dialog open={!!previewSegment} onOpenChange={(open) => !open && setPreviewSegment(null)}>
                <DialogContent className="max-w-3xl rounded-2xl bg-white p-6 shadow-xl border-[#C8DCF8]">
                    <DialogHeader>
                        <div className="flex items-center justify-between">
                            <div>
                                <DialogTitle className="text-lg font-bold text-[#0A1F44]">
                                    Segment Audience Preview: {previewSegment?.name}
                                </DialogTitle>
                                <DialogDescription className="text-xs text-muted-foreground">
                                    Showing sample matching {previewSegment?.entity_type}s (total audience:{' '}
                                    <span className="font-semibold text-[#0057C6]">{previewTotal}</span> records).
                                </DialogDescription>
                            </div>
                        </div>
                    </DialogHeader>

                    <div className="mt-4 max-h-[60vh] overflow-y-auto rounded-xl border border-[#C8DCF8]">
                        {previewLoading ? (
                            <div className="py-12 text-center text-xs text-muted-foreground">
                                <RefreshCw className="mx-auto h-5 w-5 animate-spin text-[#0057C6]" />
                                <p className="mt-2">Evaluating segment rules across database...</p>
                            </div>
                        ) : previewData.length === 0 ? (
                            <div className="py-10 text-center text-xs text-muted-foreground">
                                No records currently match this segment's criteria.
                            </div>
                        ) : (
                            <table className="w-full text-left text-xs">
                                <thead className="border-b border-[#C8DCF8] bg-[#F8FAFC] font-semibold text-[#0A1F44]">
                                    <tr>
                                        <th className="px-4 py-2.5">Identifier</th>
                                        <th className="px-3 py-2.5">Name / Label</th>
                                        <th className="px-3 py-2.5">Contact Detail</th>
                                        <th className="px-3 py-2.5">Status / Score</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-[#EEF4FB]">
                                    {previewData.map((row: any) => {
                                        const label =
                                            row.first_name || row.last_name
                                                ? `${row.first_name || ''} ${row.last_name || ''}`.trim()
                                                : row.name || row.company_name || `Record #${row.id}`;
                                        return (
                                            <tr key={row.id} className="hover:bg-[#F8FAFC]">
                                                <td className="px-4 py-2 font-mono text-[11px] text-[#0057C6]">
                                                    {row.number || `#${row.id}`}
                                                </td>
                                                <td className="px-3 py-2 font-medium text-[#0A1F44]">{label}</td>
                                                <td className="px-3 py-2 text-muted-foreground">
                                                    {row.email || row.phone || '—'}
                                                </td>
                                                <td className="px-3 py-2">
                                                    {row.status ? (
                                                        <span className="rounded-md bg-[#EEF4FB] px-2 py-0.5 text-[10px] font-semibold capitalize text-[#0057C6]">
                                                            {row.status}
                                                        </span>
                                                    ) : row.score_badge ? (
                                                        <span className="rounded-md bg-amber-50 px-2 py-0.5 text-[10px] font-semibold capitalize text-amber-700">
                                                            {row.score_badge}
                                                        </span>
                                                    ) : (
                                                        '—'
                                                    )}
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        )}
                    </div>

                    <DialogFooter className="pt-3">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setPreviewSegment(null)}
                            className="rounded-xl border-[#C8DCF8]"
                        >
                            Close
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </div>
    );
}

SegmentsIndex.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;

