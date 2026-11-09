import { Head, usePage } from '@inertiajs/react';
import {
    ChevronDown,
    ChevronUp,
    Download,
    Plus,
    Search,
    SlidersHorizontal,
    X,
} from 'lucide-react';
import { useState, type ReactNode } from 'react';
import FlashMessage from '../../../components/common/flash-message';
import ModuleSubnav from '../../../components/common/module-subnav';
import PageHeader from '../../../components/common/page-header';
import YajraTable, { type YajraColumn, type YajraTableHandle } from '../../../components/common/yajra-table';
import StatCards, { type Stat } from '../../../components/crm/stat-cards';
import ButtonLink from '../../../components/ui/button-link';
import useDebouncedValue from '../../../hooks/use-debounced-value';
import AppLayout from '../../../layouts/app-layout';

type StageOption = { key: string; label: string };
type LookupOption = { id: number; name?: string; label?: string };
type UserOption = { id: number; name: string };

type PageProps = {
    filters: {
        onboarding_stage: string;
        kyc_status: string;
        school_type_id: string;
        sales_owner_id: string;
        implementation_owner_id: string;
        overdue_only: string;
    };
    stats: Stat[];
    stages: StageOption[];
    kycStatuses: StageOption[];
    schoolTypes: LookupOption[];
    users: UserOption[];
};

const columns: YajraColumn[] = [
    { data: 'school', title: 'School' },
    { data: 'type', title: 'School Type', searchable: false, orderable: false },
    { data: 'stage', title: 'Onboarding Stage', searchable: false },
    { data: 'kyc_status', title: 'KYC Status', searchable: false },
    { data: 'sizing', title: 'Students & Branches', searchable: false },
    { data: 'bank_partner', title: 'Bank Branch & District', searchable: false, orderable: false },
    { data: 'owners', title: 'Sales & Implementation', searchable: false, orderable: false },
    { data: 'actions', title: 'Actions', orderable: false, searchable: false, className: 'text-right' },
];

export default function SchoolsIndex() {
    const { filters, stats = [], stages = [], kycStatuses = [], schoolTypes = [], users = [] } = usePage<PageProps>().props;

    const [searchTerm, setSearchTerm] = useState('');
    const debouncedSearch = useDebouncedValue(searchTerm, 300);

    const [values, setValues] = useState<Record<string, string>>({
        onboarding_stage: filters?.onboarding_stage ?? '',
        kyc_status: filters?.kyc_status ?? '',
        school_type_id: filters?.school_type_id ?? '',
        sales_owner_id: filters?.sales_owner_id ?? '',
        implementation_owner_id: filters?.implementation_owner_id ?? '',
        overdue_only: filters?.overdue_only ?? '',
    });

    // Default open so the secondary filters are immediately visible on the frontend
    const [showAdvancedFilters, setShowAdvancedFilters] = useState(true);
    const [tableHandle, setTableHandle] = useState<YajraTableHandle | null>(null);

    const activeFilterCount = [
        values.onboarding_stage,
        values.kyc_status,
        values.school_type_id,
        values.sales_owner_id,
        values.implementation_owner_id,
        values.overdue_only,
    ].filter(Boolean).length;

    function handleFilterChange(name: string, value: string) {
        setValues((current) => ({ ...current, [name]: value }));
    }

    function handleClearFilters() {
        setSearchTerm('');
        setValues({
            onboarding_stage: '',
            kyc_status: '',
            school_type_id: '',
            sales_owner_id: '',
            implementation_owner_id: '',
            overdue_only: '',
        });
    }

    function handleExport() {
        const currentSearch = searchTerm || tableHandle?.search() || '';
        const params = new URLSearchParams({
            ...(values.onboarding_stage ? { onboarding_stage: values.onboarding_stage } : {}),
            ...(values.kyc_status ? { kyc_status: values.kyc_status } : {}),
            ...(values.school_type_id ? { school_type_id: values.school_type_id } : {}),
            ...(values.sales_owner_id ? { sales_owner_id: values.sales_owner_id } : {}),
            ...(values.implementation_owner_id ? { implementation_owner_id: values.implementation_owner_id } : {}),
            ...(values.overdue_only ? { overdue_only: values.overdue_only } : {}),
            ...(currentSearch ? { search: currentSearch } : {}),
        });

        window.location.href = `/crm/schools/export?${params.toString()}`;
    }

    // Quick filter preset helpers
    const isAll = !values.onboarding_stage && !values.overdue_only && !values.kyc_status;
    const isLive = values.onboarding_stage === 'go_live';
    const isOverdue = values.overdue_only === '1';
    const isKycPending = values.kyc_status === 'received' || values.kyc_status === 'sent';

    return (
        <>
            <Head title="Schools · CRM" />
            <PageHeader
                variant="hero"
                breadcrumbs={[{ label: 'CRM', href: '/crm/leads' }, { label: 'Schools' }]}
                title="Schools & Onboarding"
                description="School onboarding pipeline, KYC verification, campus branches, and implementation checklists."
                actions={
                    <ButtonLink href="/crm/schools/create">
                        <Plus className="size-4" />
                        New School
                    </ButtonLink>
                }
            />

            <ModuleSubnav module="schools" className="flex lg:flex" />
            <FlashMessage />
            <StatCards stats={stats} />

            {/* Filter & Search Card (Unified AIT Brand Palette) */}
            <div className="mb-4 rounded-2xl border border-border bg-card p-3.5 shadow-2xs">
                {/* Top Row: Search Input + Action Buttons */}
                <div className="flex flex-wrap items-center justify-between gap-3">
                    {/* Integrated Search Bar */}
                    <div className="relative min-w-[260px] flex-1">
                        <Search className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                        <input
                            type="text"
                            value={searchTerm}
                            onChange={(e) => setSearchTerm(e.target.value)}
                            placeholder="Search by school name, code, bank branch, or district..."
                            className="h-9 w-full rounded-xl border border-input bg-background pl-9 pr-8 text-xs font-medium text-foreground placeholder:text-muted-foreground focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20"
                        />
                        {searchTerm && (
                            <button
                                type="button"
                                onClick={() => setSearchTerm('')}
                                className="absolute right-2.5 top-1/2 -translate-y-1/2 text-muted-foreground hover:text-foreground"
                                aria-label="Clear search"
                            >
                                <X className="size-3.5" />
                            </button>
                        )}
                    </div>

                    {/* Secondary Filter Toggle + Clear + Export */}
                    <div className="flex items-center gap-2">
                        {/* Toggle Collapsible Secondary Filters Button */}
                        <button
                            type="button"
                            onClick={() => setShowAdvancedFilters((v) => !v)}
                            className={`inline-flex h-9 items-center gap-1.5 rounded-xl border px-3 text-xs font-semibold transition-all ${
                                showAdvancedFilters
                                    ? 'border-primary/40 bg-primary/10 text-primary'
                                    : 'border-input bg-card text-foreground hover:bg-muted'
                            }`}
                            title={showAdvancedFilters ? 'Collapse secondary filters' : 'Expand secondary filters'}
                        >
                            <SlidersHorizontal className="size-3.5" />
                            <span>{showAdvancedFilters ? 'Hide Filters' : 'Secondary Filters'}</span>
                            {activeFilterCount > 0 && (
                                <span className="flex size-4 items-center justify-center rounded-full bg-primary text-[10px] font-bold text-primary-foreground">
                                    {activeFilterCount}
                                </span>
                            )}
                            {showAdvancedFilters ? (
                                <ChevronUp className="size-3.5 text-muted-foreground" />
                            ) : (
                                <ChevronDown className="size-3.5 text-muted-foreground" />
                            )}
                        </button>

                        {(activeFilterCount > 0 || searchTerm) && (
                            <button
                                type="button"
                                onClick={handleClearFilters}
                                className="inline-flex h-9 items-center gap-1 rounded-xl px-2.5 text-xs font-semibold text-muted-foreground transition-colors hover:text-foreground"
                            >
                                <X className="size-3.5" />
                                Clear
                            </button>
                        )}

                        <button
                            type="button"
                            onClick={handleExport}
                            className="inline-flex h-9 items-center gap-1.5 rounded-xl border border-input bg-card px-3 text-xs font-semibold text-foreground shadow-2xs transition-colors hover:bg-muted"
                        >
                            <Download className="size-3.5" />
                            <span>Export</span>
                        </button>
                    </div>
                </div>

                {/* Second Row: Quick Filter Presets (AIT Logo & Brand Colors Only) */}
                <div className="mt-2.5 flex flex-wrap items-center gap-1.5">
                    <span className="mr-1 text-[11px] font-bold uppercase tracking-wider text-muted-foreground">
                        Status:
                    </span>
                    <button
                        type="button"
                        onClick={() => {
                            handleFilterChange('onboarding_stage', '');
                            handleFilterChange('overdue_only', '');
                            handleFilterChange('kyc_status', '');
                        }}
                        className={`rounded-lg px-3 py-1 text-xs font-semibold transition-all ${
                            isAll
                                ? 'bg-primary text-primary-foreground shadow-2xs'
                                : 'text-muted-foreground hover:bg-muted hover:text-foreground'
                        }`}
                    >
                        All Schools
                    </button>
                    <button
                        type="button"
                        onClick={() => {
                            handleFilterChange('onboarding_stage', '');
                            handleFilterChange('overdue_only', '');
                            handleFilterChange('kyc_status', isKycPending ? '' : 'received');
                        }}
                        className={`rounded-lg px-3 py-1 text-xs font-semibold transition-all ${
                            isKycPending
                                ? 'bg-primary text-primary-foreground shadow-2xs'
                                : 'text-muted-foreground hover:bg-muted hover:text-foreground'
                        }`}
                    >
                        KYC Pending
                    </button>
                    <button
                        type="button"
                        onClick={() => {
                            handleFilterChange('overdue_only', values.overdue_only === '1' ? '' : '1');
                        }}
                        className={`rounded-lg px-3 py-1 text-xs font-semibold transition-all ${
                            isOverdue
                                ? 'bg-primary text-primary-foreground shadow-2xs'
                                : 'text-muted-foreground hover:bg-muted hover:text-foreground'
                        }`}
                    >
                        Overdue Only
                    </button>
                    <button
                        type="button"
                        onClick={() => {
                            handleFilterChange('onboarding_stage', isLive ? '' : 'go_live');
                        }}
                        className={`rounded-lg px-3 py-1 text-xs font-semibold transition-all ${
                            isLive
                                ? 'bg-primary text-primary-foreground shadow-2xs'
                                : 'text-muted-foreground hover:bg-muted hover:text-foreground'
                        }`}
                    >
                        Live & Active
                    </button>
                </div>

                {/* Collapsible Secondary Filter Bar (5-Column Grid with labels) */}
                {showAdvancedFilters && (
                    <div className="mt-3.5 grid gap-3 border-t border-border pt-3.5 sm:grid-cols-2 lg:grid-cols-5">
                        <div>
                            <label className="mb-1 block text-[11px] font-bold uppercase tracking-wider text-muted-foreground">
                                Onboarding Stage
                            </label>
                            <select
                                value={values.onboarding_stage}
                                onChange={(e) => handleFilterChange('onboarding_stage', e.target.value)}
                                className="h-9 w-full rounded-lg border border-input bg-background px-2.5 text-xs font-medium text-foreground focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20"
                            >
                                <option value="">All Stages ({stages.length})</option>
                                {stages.map((s) => (
                                    <option key={s.key} value={s.key}>
                                        {s.label}
                                    </option>
                                ))}
                            </select>
                        </div>

                        <div>
                            <label className="mb-1 block text-[11px] font-bold uppercase tracking-wider text-muted-foreground">
                                School Type
                            </label>
                            <select
                                value={values.school_type_id}
                                onChange={(e) => handleFilterChange('school_type_id', e.target.value)}
                                className="h-9 w-full rounded-lg border border-input bg-background px-2.5 text-xs font-medium text-foreground focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20"
                            >
                                <option value="">All Types</option>
                                {schoolTypes.map((t) => (
                                    <option key={t.id} value={String(t.id)}>
                                        {t.label ?? t.name}
                                    </option>
                                ))}
                            </select>
                        </div>

                        <div>
                            <label className="mb-1 block text-[11px] font-bold uppercase tracking-wider text-muted-foreground">
                                KYC Status
                            </label>
                            <select
                                value={values.kyc_status}
                                onChange={(e) => handleFilterChange('kyc_status', e.target.value)}
                                className="h-9 w-full rounded-lg border border-input bg-background px-2.5 text-xs font-medium text-foreground focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20"
                            >
                                <option value="">All KYC Statuses</option>
                                {kycStatuses.map((k) => (
                                    <option key={k.key} value={k.key}>
                                        {k.label}
                                    </option>
                                ))}
                            </select>
                        </div>

                        <div>
                            <label className="mb-1 block text-[11px] font-bold uppercase tracking-wider text-muted-foreground">
                                Sales Owner
                            </label>
                            <select
                                value={values.sales_owner_id}
                                onChange={(e) => handleFilterChange('sales_owner_id', e.target.value)}
                                className="h-9 w-full rounded-lg border border-input bg-background px-2.5 text-xs font-medium text-foreground focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20"
                            >
                                <option value="">All Sales Owners</option>
                                {users.map((u) => (
                                    <option key={u.id} value={String(u.id)}>
                                        {u.name}
                                    </option>
                                ))}
                            </select>
                        </div>

                        <div>
                            <label className="mb-1 block text-[11px] font-bold uppercase tracking-wider text-muted-foreground">
                                Implementation Owner
                            </label>
                            <select
                                value={values.implementation_owner_id}
                                onChange={(e) => handleFilterChange('implementation_owner_id', e.target.value)}
                                className="h-9 w-full rounded-lg border border-input bg-background px-2.5 text-xs font-medium text-foreground focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20"
                            >
                                <option value="">All Impl. Owners</option>
                                {users.map((u) => (
                                    <option key={u.id} value={String(u.id)}>
                                        {u.name}
                                    </option>
                                ))}
                            </select>
                        </div>
                    </div>
                )}
            </div>

            <YajraTable
                variant="table"
                ajaxUrl="/crm/schools/data"
                columns={columns}
                order={[0, 'asc']}
                params={values}
                search={debouncedSearch}
                controls="paging"
                onReady={setTableHandle}
                emptyMessage="No schools registered yet. Click New School to start onboarding."
            />
        </>
    );
}

SchoolsIndex.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
