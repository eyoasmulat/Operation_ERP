import { Head, router, useForm } from '@inertiajs/react';
import {
    Activity,
    CheckCircle2,
    ChevronDown,
    Database,
    Download,
    Eye,
    Filter,
    Layers,
    Plus,
    RefreshCw,
    Trash2,
    Users,
    X,
} from 'lucide-react';
import { useCallback, useState, type FormEvent, type ReactNode } from 'react';
import { FilterSelect } from '../../../components/common/filter-select';
import ModuleSubnav from '../../../components/common/module-subnav';
import PageHeader from '../../../components/common/page-header';
import YajraTable, { type YajraColumn, type YajraTableHandle } from '../../../components/common/yajra-table';
import { Button } from '../../../components/shadcn/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '../../../components/shadcn/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '../../../components/shadcn/dropdown-menu';
import { Input } from '../../../components/shadcn/input';
import { Textarea } from '../../../components/shadcn/textarea';
import AppLayout from '../../../layouts/app-layout';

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
    kpis?: {
        total_segments: number;
        dynamic_count: number;
        static_count: number;
        active_count: number;
    };
    filters: {
        entity_type?: string;
    };
    sources: { id: number; name: string }[];
    campaigns: { id: number; name: string; number: string }[];
    statuses: { code: string; name: string }[];
    entityTypes: { value: string; label: string }[];
};

const columns: YajraColumn[] = [
    { data: 'name', title: 'Segment Name', orderable: true },
    { data: 'entity_type', title: 'Target Entity', orderable: true },
    { data: 'segment_type', title: 'Type', orderable: true },
    { data: 'audience_size', title: 'Audience Size', searchable: false, orderable: false },
    { data: 'status', title: 'Status', orderable: true },
    { data: 'owner', title: 'Owner', searchable: false, orderable: false },
    { data: 'actions', title: 'Actions', searchable: false, orderable: false, className: 'text-right' },
];

export default function SegmentsIndex({
    kpis,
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
    const [entityType, setEntityType] = useState(filters.entity_type || '');
    const [segmentType, setSegmentType] = useState('');
    const [reloadKey, setReloadKey] = useState(0);
    const [tableHandle, setTableHandle] = useState<YajraTableHandle | null>(null);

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

    const params: Record<string, string> = {};
    if (entityType) params.entity_type = entityType;
    if (segmentType) params.segment_type = segmentType;

    const hasActiveFilters = Boolean(entityType || segmentType);

    function clearFilters() {
        setEntityType('');
        setSegmentType('');
        tableHandle?.clearSearch();
    }

    function handleExport(format: 'csv' | 'xlsx') {
        const currentSearch = tableHandle?.search() || '';
        const orderParams = tableHandle?.getOrderParams() || {};

        const exportParams = new URLSearchParams({
            format,
            ...(entityType ? { entity_type: entityType } : {}),
            ...(segmentType ? { segment_type: segmentType } : {}),
            ...(currentSearch ? { search: currentSearch } : {}),
            ...(orderParams.sort ? { sort: orderParams.sort, direction: orderParams.direction || 'asc' } : {}),
        });

        window.location.href = `/crm/segments/export?${exportParams.toString()}`;
    }

    function handleCreateSubmit(e: FormEvent) {
        e.preventDefault();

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
            preserveScroll: true,
            onSuccess: () => {
                setIsCreateOpen(false);
                reset();
                setReloadKey((k) => k + 1);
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

    const onAction = useCallback((action: string, actionData: DOMStringMap) => {
        if (action === 'preview') {
            handleOpenPreview({
                id: Number(actionData.id),
                name: actionData.name || '',
                entity_type: (actionData.entity || 'lead') as any,
                segment_type: (actionData.type || 'dynamic') as any,
            } as Segment);
        } else if (action === 'delete') {
            if (confirm(`Are you sure you want to archive segment "${actionData.name}"?`)) {
                router.delete(`/crm/segments/${actionData.id}`, {
                    preserveScroll: true,
                    onSuccess: () => setReloadKey((k) => k + 1),
                });
            }
        }
    }, []);

    // Accurate Global KPI Counts from backend query
    const totalSegments = kpis?.total_segments ?? 0;
    const dynamicCount = kpis?.dynamic_count ?? 0;
    const staticCount = kpis?.static_count ?? 0;
    const activeCount = kpis?.active_count ?? 0;

    const segmentToolbar = (
        <div className="flex flex-wrap items-center gap-2">
            <FilterSelect label="Entity" value={entityType} onChange={setEntityType} options={entityTypes} />
            <FilterSelect
                label="Type"
                value={segmentType}
                onChange={setSegmentType}
                options={[
                    { value: 'dynamic', label: 'Dynamic Rules' },
                    { value: 'static', label: 'Static List' },
                ]}
            />

            {hasActiveFilters && (
                <Button variant="ghost" size="sm" onClick={clearFilters} className="h-9 rounded-lg text-xs text-muted-foreground hover:text-foreground">
                    <X className="mr-1 size-3.5" /> Clear
                </Button>
            )}

            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <Button variant="outline" size="sm" className="h-9 rounded-lg text-xs font-semibold">
                        <Download className="mr-1 size-3.5" />
                        Export
                        <ChevronDown className="ml-1 size-3 opacity-60" />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" className="w-48">
                    <DropdownMenuItem onClick={() => handleExport('csv')}>
                        Export CSV
                    </DropdownMenuItem>
                    <DropdownMenuItem onClick={() => handleExport('xlsx')}>
                        Export Excel
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </div>
    );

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

            {/* Segments Yajra Table */}
            <YajraTable
                ajaxUrl="/crm/segments/data"
                columns={columns}
                order={[0, 'asc']}
                params={params}
                reloadKey={reloadKey}
                toolbar={segmentToolbar}
                variant="table"
                itemsLabel="segments"
                searchPlaceholder="Search segments by name or description..."
                emptyMessage="No segments found."
                onAction={onAction}
                onReady={setTableHandle}
            />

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

